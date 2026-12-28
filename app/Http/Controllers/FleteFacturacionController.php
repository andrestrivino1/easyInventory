<?php

namespace App\Http\Controllers;

use App\Models\Liquidacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Fletes por facturar (pedido de Paola, 22-dic). Cada viaje con manifiesto queda pendiente
 * hasta que se anota el número de la factura de Siigo; así Paola no tiene que buscar los
 * manifiestos placa por placa en la página del Ministerio. Una factura puede agrupar
 * varios manifiestos. Cuando haya API de Siigo, la factura se creará desde aquí.
 */
class FleteFacturacionController extends Controller
{
    public const ROLES = ['admin', 'asistente_contable'];

    /** Los viajes viejos no se revisan (Paola, 22-dic): la lista arranca aquí salvo que se cambie el filtro. */
    public const DESDE_DEFAULT = '2026-11-01';

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(in_array(Auth::user()->rol, self::ROLES, true), 403);

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $estado = in_array($request->query('estado'), ['pendientes', 'facturadas', 'todas'], true)
            ? $request->query('estado') : 'pendientes';
        $desde = $request->has('desde') ? $request->query('desde') : self::DESDE_DEFAULT;
        $hasta = $request->query('hasta');
        $q = trim((string) $request->query('q'));

        $base = Liquidacion::query()
            ->when($desde, fn ($query, $v) => $query->where('fecha_inicio', '>=', $v))
            ->when($hasta, fn ($query, $v) => $query->where('fecha_inicio', '<=', $v))
            ->when($q !== '', fn ($query) => $query->where(function ($w) use ($q) {
                $w->where('numero_mfto', 'like', "%{$q}%")
                    ->orWhere('transportadora', 'like', "%{$q}%")
                    ->orWhere('vehicle_plate', 'like', '%' . strtoupper($q) . '%')
                    ->orWhere('factura_numero', 'like', "%{$q}%");
            }));

        $fletes = (clone $base)->facturables()
            ->when($estado === 'pendientes', fn ($query) => $query->whereNull('factura_numero'))
            ->when($estado === 'facturadas', fn ($query) => $query->whereNotNull('factura_numero'))
            ->with(['driver', 'route', 'facturador'])
            ->orderBy('fecha_inicio')->orderBy('id')
            ->paginate(50)->withQueryString();

        $pendientes = (clone $base)->facturables()->whereNull('factura_numero');
        $resumen = [
            'pendientes' => (clone $pendientes)->count(),
            'valor_pendiente' => (int) (clone $pendientes)->sum('valor_flete'),
            'sin_manifiesto' => (clone $base)->sinManifiesto()->count(),
        ];

        return view('fletes.index', compact('fletes', 'resumen', 'estado', 'desde', 'hasta', 'q'));
    }

    /** Anota la factura de Siigo en uno o varios manifiestos (una factura puede agrupar varios). */
    public function facturar(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:50',
            'ids.*' => 'integer',
            'factura_numero' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\- ]+$/'],
            'facturada_at' => 'required|date|before_or_equal:today',
        ], [
            'ids.required' => 'Seleccione al menos un manifiesto.',
            'factura_numero.required' => 'Escriba el número de la factura de Siigo (por ejemplo FV-2-510).',
            'factura_numero.regex' => 'El número de factura solo puede tener letras, números y guiones.',
            'facturada_at.before_or_equal' => 'La fecha de la factura no puede ser futura.',
        ]);

        $fletes = Liquidacion::facturables()->whereIn('id', $data['ids'])->get();
        if ($fletes->count() !== count(array_unique($data['ids']))) {
            return back()->with('error', 'Algún viaje ya no se puede facturar (anulado o sin manifiesto). Recargue la página.');
        }
        $yaFacturadas = $fletes->filter->isFacturada();
        if ($yaFacturadas->isNotEmpty()) {
            return back()->with('error', 'El manifiesto ' . $yaFacturadas->first()->numero_mfto . ' ya tiene la factura ' . $yaFacturadas->first()->factura_numero . '.');
        }

        $numero = strtoupper(trim(preg_replace('/\s+/', ' ', $data['factura_numero'])));
        foreach ($fletes as $flete) {
            $flete->forceFill([
                'factura_numero' => $numero,
                'facturada_at' => $data['facturada_at'],
                'facturada_by' => $request->user()->id,
            ])->save();
        }

        $n = $fletes->count();

        return back()->with('success', $n === 1
            ? "Manifiesto {$fletes->first()->numero_mfto} marcado con la factura {$numero}."
            : "{$n} manifiestos marcados con la factura {$numero}.");
    }

    /** Quita la factura anotada (por si se equivocaron de número o se anuló en Siigo). */
    public function desmarcar(Liquidacion $liquidacion)
    {
        abort_unless($liquidacion->isFacturada(), 404);
        $numero = $liquidacion->factura_numero;
        $liquidacion->forceFill(['factura_numero' => null, 'facturada_at' => null, 'facturada_by' => null])->save();

        return back()->with('success', "Se quitó la factura {$numero} del manifiesto {$liquidacion->numero_mfto}.");
    }

    /** ReteICA como venga en el manifiesto (Paola, 22-dic). */
    public function reteica(Request $request, Liquidacion $liquidacion)
    {
        abort_if($liquidacion->isFacturada(), 422, 'El manifiesto ya está facturado.');
        $data = $request->validate([
            'reteica_por_mil' => 'required|numeric|min:0|max:20',
        ], ['reteica_por_mil.*' => 'El ReteICA debe ser un número entre 0 y 20 por mil.']);

        $liquidacion->forceFill(['reteica_por_mil' => $data['reteica_por_mil']])->save();

        return back()->with('success', "ReteICA del manifiesto {$liquidacion->numero_mfto}: " . rtrim(rtrim(number_format($data['reteica_por_mil'], 2, ',', ''), '0'), ',') . ' por mil.');
    }

    public function manifiesto(Liquidacion $liquidacion)
    {
        abort_if(! $liquidacion->manifiesto_pdf_path || ! Storage::exists($liquidacion->manifiesto_pdf_path), 404, 'Este viaje no tiene el PDF del manifiesto.');

        return Storage::response($liquidacion->manifiesto_pdf_path, 'manifiesto-' . ($liquidacion->numero_mfto ?: $liquidacion->id) . '.pdf');
    }
}
