<?php

namespace App\Support;

use setasign\Fpdi\Fpdi;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Hace que un PDF se pueda unir con FPDI (libmergepdf).
 *
 * El parser gratuito de FPDI no lee PDF 1.5+ con "object streams" / xref
 * comprimidos (típico de facturas escaneadas o exportadas desde Office).
 * Esos PDFs se reescriben con Ghostscript a PDF 1.4 en una copia temporal;
 * el original no se toca. Si no hay Ghostscript, se devuelve la ruta original
 * y quien llama lo omite como antes.
 */
class PdfCompat
{
    /** @var string[] copias temporales a borrar al final de la petición */
    private static array $temporary = [];

    private static ?string $binary = null;

    /** Ruta legible por FPDI: la original o una copia convertida. */
    public static function readable(string $path): string
    {
        if (! is_file($path) || self::fpdiCanRead($path)) {
            return $path;
        }

        $converted = self::convert($path);
        if ($converted !== null && self::fpdiCanRead($converted)) {
            return $converted;
        }

        return $path;
    }

    public static function fpdiCanRead(string $path): bool
    {
        try {
            $fpdi = new Fpdi();
            $pages = $fpdi->setSourceFile($path);
            for ($page = 1; $page <= $pages; $page++) {
                $fpdi->importPage($page);
            }

            return $pages > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function convert(string $path): ?string
    {
        $gs = self::binary();
        if ($gs === null) {
            \Log::warning('PdfCompat: no hay Ghostscript para convertir ' . basename($path));

            return null;
        }

        $target = tempnam(sys_get_temp_dir(), 'pdfc_');
        if ($target === false) {
            return null;
        }
        @unlink($target);
        $target .= '.pdf';

        $process = new Process([
            $gs, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE',
            '-sDEVICE=pdfwrite', '-dCompatibilityLevel=1.4',
            '-sOutputFile=' . $target, $path,
        ]);
        $process->setTimeout(120);

        try {
            $process->run();
        } catch (\Throwable $e) {
            \Log::warning('PdfCompat: Ghostscript falló con ' . basename($path) . ': ' . $e->getMessage());
            @unlink($target);

            return null;
        }

        if (! $process->isSuccessful() || ! is_file($target) || filesize($target) === 0) {
            \Log::warning('PdfCompat: Ghostscript no pudo convertir ' . basename($path) . ': ' . substr($process->getErrorOutput(), 0, 300));
            @unlink($target);

            return null;
        }

        self::remember($target);

        return $target;
    }

    private static function binary(): ?string
    {
        if (self::$binary !== null) {
            return self::$binary ?: null;
        }

        $configured = env('GHOSTSCRIPT_BINARY');
        if ($configured && is_file($configured)) {
            return self::$binary = $configured;
        }

        $finder = new ExecutableFinder();
        foreach (['gs', 'gswin64c', 'gswin32c'] as $name) {
            if ($found = $finder->find($name, null, ['/usr/bin', '/usr/local/bin'])) {
                return self::$binary = $found;
            }
        }
        self::$binary = '';

        return null;
    }

    private static function remember(string $file): void
    {
        if (empty(self::$temporary)) {
            register_shutdown_function(static function () {
                foreach (self::$temporary as $tmp) {
                    @unlink($tmp);
                }
            });
        }
        self::$temporary[] = $file;
    }
}
