<?php

namespace App\Http\Controllers;

use App\Models\ClientTransfer;
use App\Services\ClientTransferService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Transferencia entre clientes: pasar cajas de una bodega de cliente a otra en Buenaventura. */
class ClientTransferController extends Controller
{
    private $service;

    public function __construct(ClientTransferService $service)
    {
        $this->service = $service;
    }

    private function authorizeUser(): void
    {
        abort_unless(in_array(Auth::user()->rol, ['admin', 'funcionario'], true), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeUser();

        $warehouses = $this->service->warehouses();
        $fromId = (int) $request->query('from', old('from_warehouse_id', 0));
        $from = $warehouses->firstWhere('id', $fromId);
        $stock = $from ? $this->service->stock($from->id) : collect();

        $history = ClientTransfer::with(['from', 'to', 'user', 'voidedBy', 'items.product'])
            ->latest('id')
            ->limit(30)
            ->get();

        return view('client-transfers.index', [
            'warehouses' => $warehouses,
            'from' => $from,
            'toId' => (int) $request->query('to', old('to_warehouse_id', 0)),
            'stock' => $stock,
            'history' => $history,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeUser();

        $data = $request->validate([
            'from_warehouse_id' => 'required|integer|exists:warehouses,id',
            'to_warehouse_id' => 'required|integer|exists:warehouses,id',
            'note' => 'nullable|string|max:255',
            'lines' => 'required|array',
            'lines.*.container_id' => 'required|integer',
            'lines.*.product_id' => 'required|integer',
            'lines.*.sheets_per_box' => 'required|numeric',
            'lines.*.boxes' => 'nullable|integer|min:0',
        ], [
            'to_warehouse_id.required' => 'Elija el cliente que recibe.',
        ]);

        $transfer = $this->service->transfer(
            (int) $data['from_warehouse_id'],
            (int) $data['to_warehouse_id'],
            $data['lines'],
            Auth::user(),
            $data['note'] ?? null
        );

        $transfer->load('from', 'to');
        $boxes = $transfer->items()->sum('boxes');

        return redirect()->route('client-transfers.index', ['from' => $transfer->from_warehouse_id])
            ->with('success', "Listo: {$boxes} cajas pasaron de {$transfer->from->nombre} a {$transfer->to->nombre}.");
    }

    public function void(ClientTransfer $clientTransfer)
    {
        $this->authorizeUser();

        $this->service->void($clientTransfer, Auth::user());

        return redirect()->route('client-transfers.index', ['from' => $clientTransfer->from_warehouse_id])
            ->with('success', 'Transferencia anulada: las cajas volvieron a ' . $clientTransfer->from->nombre . '.');
    }
}
