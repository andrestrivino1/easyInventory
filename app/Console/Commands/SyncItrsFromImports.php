<?php

namespace App\Console\Commands;

use App\Models\Import;
use App\Services\ItrService;
use Illuminate\Console\Command;

class SyncItrsFromImports extends Command
{
    protected $signature = 'itr:sync-from-imports';
    protected $description = 'Crea registros ITR para importaciones con arribo o confirmación de admin que aún no tienen ITR';

    public function handle(ItrService $itrs)
    {
        $imports = Import::where(function ($query) {
                $query->whereNotNull('actual_arrival_date')
                    ->orWhereNotNull('admin_confirmed_at');
            })
            ->whereDoesntHave('itr')
            ->get();

        if ($imports->isEmpty()) {
            $this->info('No hay importaciones pendientes de ITR.');
            return 0;
        }

        foreach ($imports as $import) {
            $itrs->ensureForImport($import);
            $this->line('ITR creado para importación DO: ' . ($import->do_code ?? $import->id));
        }

        $this->info("Se crearon {$imports->count()} registro(s) ITR.");
        return 0;
    }
}
