<?php

namespace App\Services\Mail;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Limpia el HTML de un correo antes de mostrarlo (spec 010, US2). Es una capa
 * adicional: la protección principal es el iframe sandbox sin scripts y la CSP
 * de la respuesta.
 */
class HtmlSanitizer
{
    private const DROP_TAGS = ['script', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form', 'input', 'button', 'textarea', 'select', 'base', 'meta', 'link'];

    /**
     * @param array<string, string> $inline content-id => data: URI de las imágenes incrustadas.
     */
    public function clean(string $html, array $inline = []): string
    {
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($doc);

        foreach (self::DROP_TAGS as $tag) {
            foreach (iterator_to_array($doc->getElementsByTagName($tag)) as $node) {
                $node->parentNode->removeChild($node);
            }
        }

        foreach (iterator_to_array($xpath->query('//*')) as $element) {
            /** @var DOMElement $element */
            foreach (iterator_to_array($element->attributes) as $attribute) {
                $name = strtolower($attribute->name);
                $value = trim($attribute->value);

                if (str_starts_with($name, 'on')
                    || (in_array($name, ['href', 'src', 'action', 'formaction', 'background', 'xlink:href'], true)
                        && preg_match('/^\s*(javascript|vbscript|data:text\/html)/i', $value))) {
                    $element->removeAttribute($attribute->name);
                }
            }

            // Imágenes incrustadas (cid:) => data: URI.
            if ($element->tagName === 'img' && preg_match('/^cid:(.+)$/i', $element->getAttribute('src'), $m)) {
                $cid = trim($m[1], '<>');
                if (isset($inline[$cid])) {
                    $element->setAttribute('src', $inline[$cid]);
                }
            }

            // Los enlaces abren fuera del sistema.
            if ($element->tagName === 'a') {
                $element->setAttribute('target', '_blank');
                $element->setAttribute('rel', 'noopener noreferrer');
            }
        }

        $body = $doc->getElementsByTagName('body')->item(0);
        $out = '';
        foreach ($body ? $body->childNodes : [] as $child) {
            $out .= $doc->saveHTML($child);
        }

        // Los <style> de la cabecera se conservan (la CSP permite estilos en línea);
        // los del cuerpo ya salen con él.
        $styles = '';
        $head = $doc->getElementsByTagName('head')->item(0);
        foreach ($head ? $head->getElementsByTagName('style') : [] as $style) {
            $styles .= $doc->saveHTML($style);
        }

        return $styles . $out;
    }
}
