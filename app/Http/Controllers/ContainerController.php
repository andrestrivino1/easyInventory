<?php

namespace App\Http\Controllers;

use App\Models\Container;
use App\Models\ImportContainer;
use App\Models\ImportContainerAllocation;
use App\Models\Warehouse;
use App\Services\ImportAllocationService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;

class ContainerController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $query = Container::with(['products', 'warehouse']);

        // cliente_funcionario: solo ve contenedores de sus bodegas asignadas
        if ($user->isClienteFuncionario()) {
            $query->whereIn('warehouse_id', $user->assignedWarehouseIds());
        }

        // Búsqueda global
        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('reference', 'like', '%' . $search . '%')
                    ->orWhere('note', 'like', '%' . $search . '%')
                    ->orWhereHas('warehouse', function ($wq) use ($search) {
                        $wq->where('nombre', 'like', '%' . $search . '%')
                            ->orWhere('ciudad', 'like', '%' . $search . '%');
                    })
                    ->orWhereHas('products', function ($pq) use ($search) {
                        $pq->where('nombre', 'like', '%' . $search . '%')
                            ->orWhere('codigo', 'like', '%' . $search . '%');
                    });
            });
        }

        $containers = $query->orderByDesc('id')->paginate(10);

        // Contenedores importados aún sin bodega de cliente (spec 009, US5b).
        $canAllocate = $this->canAllocateImports($user);
        // Se reparte lo confirmado por el admin o entregado a transporte; lo demás solo si se pide (pedidos de Pablo, 17 y 19-dic).
        $allPending = $canAllocate ? $this->pendingImportContainers() : collect();
        $showInTransit = $request->boolean('en_camino');
        [$ready, $inTransit] = $allPending->partition(fn ($c) => $c->import->isReadyToProcess());
        $pendingImports = $showInTransit ? $allPending : $ready->values();
        $inTransitCount = $inTransit->count();
        // Contenedor de stock => contenedor importado, para poder reasignar.
        $importOrigins = $canAllocate
            ? ImportContainerAllocation::whereIn('container_id', $containers->pluck('id'))
                ->with('item:id,import_container_id')
                ->get()
                ->mapWithKeys(fn ($a) => [$a->container_id => $a->item->import_container_id ?? null])
                ->filter()
            : collect();

        return view('containers.index', compact('containers', 'pendingImports', 'importOrigins', 'canAllocate', 'showInTransit', 'inTransitCount'));
    }

    /** Admin y funcionario reparten los contenedores importados entre clientes. */
    private function canAllocateImports($user): bool
    {
        return in_array($user->rol, ['admin', 'funcionario'], true);
    }

    private function pendingImportContainers()
    {
        return ImportContainer::whereHas('items')
            ->whereHas('import') // excluye importaciones eliminadas
            ->with('import', 'items.product', 'items.allocations.stockContainer')
            ->orderByDesc('id')
            ->get()
            ->filter->isPendingAllocation()
            ->values();
    }

    public function importAllocation(ImportContainer $importContainer)
    {
        abort_unless($this->canAllocateImports(Auth::user()), 403);
        abort_unless($importContainer->import, 404);

        $importContainer->load('import', 'items.product', 'items.allocations.stockContainer', 'items.allocations.warehouse');
        // Bodegas de clientes, más las que ya tengan cajas de este contenedor.
        $assignedIds = $importContainer->items->flatMap->allocations->pluck('warehouse_id')->unique();
        $warehouses = Warehouse::clientAllocationWarehouses()
            ->merge(Warehouse::whereIn('id', $assignedIds)->get())
            ->unique('id')
            ->sortBy('nombre')
            ->values();

        return view('containers.import-allocate', ['container' => $importContainer, 'warehouses' => $warehouses]);
    }

    public function importAllocationUpdate(Request $request, ImportContainer $importContainer, ImportAllocationService $service)
    {
        abort_unless($this->canAllocateImports(Auth::user()), 403);
        abort_unless($importContainer->import, 404);

        $data = $request->validate([
            'items' => 'required|array',
            'items.*' => 'integer',
            'allocations' => 'nullable|array',
            'allocations.*.*.warehouse_id' => 'nullable|integer|exists:warehouses,id',
            'allocations.*.*.boxes' => 'nullable|integer|min:0',
        ]);

        $own = $importContainer->items()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $desired = [];

        foreach ($data['items'] as $itemId) {
            $itemId = (int) $itemId;

            if (! in_array($itemId, $own, true)) {
                continue;
            }

            $desired[$itemId] = [];

            foreach ($data['allocations'][$itemId] ?? [] as $row) {
                $boxes = (int) ($row['boxes'] ?? 0);

                if ($boxes === 0) {
                    continue;
                }

                if (empty($row['warehouse_id'])) {
                    throw ValidationException::withMessages(['allocations' => 'Seleccione el cliente (bodega) de cada fila con cajas.']);
                }

                $warehouseId = (int) $row['warehouse_id'];
                $desired[$itemId][$warehouseId] = ($desired[$itemId][$warehouseId] ?? 0) + $boxes;
            }
        }

        $service->allocate($importContainer, $desired, Auth::user());

        return redirect()->route('containers.import-allocation', $importContainer)
            ->with('success', 'Asignación a clientes guardada.');
    }

    public function create()
    {
        $user = Auth::user();

        // Funcionario solo lectura
        if ($user->rol === 'funcionario') {
            return redirect()->route('containers.index')->with('error', 'No tienes permiso para realizar esta acción. Solo lectura permitida.');
        }
        // Mostrar todos los productos globales
        $products = \App\Models\Product::whereNull('almacen_id')
            ->orderBy('nombre')
            ->get();
        // Mostrar solo bodegas que reciben contenedores (acotadas a las asignadas si es cliente_funcionario)
        $warehouses = Warehouse::whereIn('id', $this->allowedWarehouseIdsForCreate($user))
            ->orderBy('nombre')
            ->get();
        return view('containers.create', compact('products', 'warehouses'));
    }
    public function store(Request $request)
    {
        $user = Auth::user();

        // Funcionario solo lectura
        if ($user->rol === 'funcionario') {
            return redirect()->route('containers.index')->with('error', 'No tienes permiso para realizar esta acción. Solo lectura permitida.');
        }

        $data = $request->validate([
            'reference' => 'required|string|max:100|unique:containers,reference',
            'note' => 'nullable|string|max:255',
            'warehouse_id' => 'required|exists:warehouses,id',
            'products' => 'required|array|min:1',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.boxes' => 'required|integer|min:0',
            'products.*.sheets_per_box' => 'required|numeric|min:0.01',
            'products.*.weight_per_box' => 'required|numeric|min:0',
        ]);

        // Validar que la bodega seleccionada recibe contenedores
        if (!Warehouse::bodegaRecibeContenedores($data['warehouse_id'])) {
            return back()->withInput()->with('error', 'Solo se pueden asignar contenedores a bodegas que reciben contenedores (Buenaventura/Pablo Rojas).');
        }

        // cliente_funcionario: la bodega destino debe estar entre sus bodegas asignadas
        if ($user->isClienteFuncionario() && !in_array((int) $data['warehouse_id'], $this->allowedWarehouseIdsForCreate($user), true)) {
            return back()->withInput()->with('error', 'Solo puedes asignar contenedores a tus bodegas asignadas.');
        }

        // Crear el contenedor
        $container = Container::create([
            'reference' => $data['reference'],
            'note' => $data['note'] ?? null,
            'warehouse_id' => $data['warehouse_id'],
        ]);

        // Asociar productos con sus cajas y láminas por caja
        // Usamos attach en lugar de sync para permitir múltiples entradas del mismo producto con diferentes láminas
        foreach ($data['products'] as $productData) {
            $container->products()->attach($productData['product_id'], [
                'boxes' => $productData['boxes'],
                'sheets_per_box' => $productData['sheets_per_box'],
                'weight_per_box' => $productData['weight_per_box'],
            ]);
        }

        // Actualizar tipo_medida y unidades_por_caja de productos
        // Los productos en contenedores siempre son tipo "caja"
        foreach ($data['products'] as $productData) {
            $product = \App\Models\Product::find($productData['product_id']);
            if ($product) {
                // Establecer tipo_medida como "caja" y actualizar unidades_por_caja
                $product->tipo_medida = 'caja';
                if ($productData['sheets_per_box'] > 0) {
                    $product->unidades_por_caja = $productData['sheets_per_box'];
                }
                $product->save();
            }
        }

        return redirect()->route('containers.index')->with('success', 'Contenedor creado correctamente. El stock se calculará automáticamente desde los contenedores.');
    }
    public function edit(Container $container)
    {
        $user = Auth::user();

        // Funcionario solo lectura
        if ($user->rol === 'funcionario') {
            return redirect()->route('containers.index')->with('error', 'No tienes permiso para realizar esta acción. Solo lectura permitida.');
        }

        // cliente_funcionario: solo contenedores de sus bodegas asignadas
        if ($redirect = $this->denyIfContainerOutOfScope($user, $container)) {
            return $redirect;
        }

        $container->load('products');

        // Para cada producto con 0 cajas, buscar de qué transferencia o salida provino
        $productOrigin = [];
        foreach ($container->products as $product) {
            if ($product->pivot->boxes == 0) {
                // Buscar en transferencias
                $transfer = \App\Models\TransferOrder::whereHas('products', function ($q) use ($product, $container) {
                    $q->where('product_id', $product->id)
                        ->where('container_id', $container->id);
                })->orderByDesc('id')->first();

                // Buscar en salidas
                $salida = \App\Models\Salida::whereHas('products', function ($q) use ($product, $container) {
                    $q->where('product_id', $product->id)
                        ->where('container_id', $container->id);
                })->orderByDesc('id')->first();

                if ($transfer) {
                    $productOrigin[$product->id] = [
                        'tipo' => 'transferencia',
                        'numero' => $transfer->order_number,
                    ];
                } elseif ($salida) {
                    $productOrigin[$product->id] = [
                        'tipo' => 'salida',
                        'numero' => $salida->salida_number,
                    ];
                } else {
                    $productOrigin[$product->id] = null;
                }
            }
        }

        // Mostrar todos los productos globales
        $products = \App\Models\Product::whereNull('almacen_id')
            ->orderBy('nombre')
            ->get();
        // Mostrar solo bodegas que reciben contenedores (acotadas a las asignadas si es cliente_funcionario)
        $warehouses = Warehouse::whereIn('id', $this->allowedWarehouseIdsForCreate($user))
            ->orderBy('nombre')
            ->get();
        return view('containers.edit', compact('container', 'products', 'warehouses', 'productOrigin'));
    }
    public function update(Request $request, Container $container)
    {
        $user = Auth::user();

        // Funcionario solo lectura
        if ($user->rol === 'funcionario') {
            return redirect()->route('containers.index')->with('error', 'No tienes permiso para realizar esta acción. Solo lectura permitida.');
        }

        $data = $request->validate([
            'reference' => 'required|string|max:100|unique:containers,reference,' . $container->id,
            'note' => 'nullable|string|max:255',
            'warehouse_id' => 'required|exists:warehouses,id',
            'products' => 'required|array|min:1',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.boxes' => 'required|integer|min:0',
            'products.*.sheets_per_box' => 'required|numeric|min:0.01',
            'products.*.weight_per_box' => 'required|numeric|min:0',
        ]);

        // Validar que la bodega seleccionada recibe contenedores
        if (!Warehouse::bodegaRecibeContenedores($data['warehouse_id'])) {
            return back()->withInput()->with('error', 'Solo se pueden asignar contenedores a bodegas que reciben contenedores (Buenaventura/Pablo Rojas).');
        }

        // cliente_funcionario: el contenedor original y el nuevo destino deben estar entre sus bodegas asignadas
        if ($user->isClienteFuncionario()) {
            if ($redirect = $this->denyIfContainerOutOfScope($user, $container)) {
                return $redirect;
            }
            if (!in_array((int) $data['warehouse_id'], $this->allowedWarehouseIdsForCreate($user), true)) {
                return back()->withInput()->with('error', 'Solo puedes asignar contenedores a tus bodegas asignadas.');
            }
        }

        // Actualizar contenedor
        $container->update([
            'reference' => $data['reference'],
            'note' => $data['note'] ?? null,
            'warehouse_id' => $data['warehouse_id'],
        ]);

        // Asociar nuevos productos
        // Primero eliminamos las relaciones existentes
        $container->products()->detach();

        // Luego agregamos las nuevas, permitiendo duplicados
        foreach ($data['products'] as $productData) {
            $container->products()->attach($productData['product_id'], [
                'boxes' => $productData['boxes'],
                'sheets_per_box' => $productData['sheets_per_box'],
                'weight_per_box' => $productData['weight_per_box'],
            ]);
        }

        // Actualizar unidades_por_caja de productos (el stock se calcula dinámicamente desde contenedores)
        foreach ($data['products'] as $productData) {
            $product = \App\Models\Product::find($productData['product_id']);
            if ($product) {
                if ($product->tipo_medida === 'caja' && $productData['sheets_per_box'] > 0) {
                    $product->unidades_por_caja = $productData['sheets_per_box'];
                    $product->save();
                }
            }
        }

        return redirect()->route('containers.index')->with('success', 'Contenedor actualizado correctamente. El stock se calculará automáticamente desde los contenedores.');
    }
    public function destroy(Container $container)
    {
        $user = Auth::user();

        // Funcionario solo lectura
        if ($user->rol === 'funcionario') {
            return redirect()->route('containers.index')->with('error', 'No tienes permiso para realizar esta acción. Solo lectura permitida.');
        }

        // cliente_funcionario no puede eliminar contenedores
        if ($user->isClienteFuncionario()) {
            return redirect()->route('containers.index')->with('error', 'No tienes permiso para eliminar contenedores.');
        }

        // El stock se calcula dinámicamente desde contenedores, no necesitamos restaurarlo
        $container->delete();
        return redirect()->route('containers.index')->with('success', 'Contenedor eliminado correctamente. El stock se actualizará automáticamente.');
    }

    public function export(Container $container)
    {
        if ($redirect = $this->denyIfContainerOutOfScope(Auth::user(), $container)) {
            return $redirect;
        }
        $container->load('products');
        $isExport = true;
        $pdf = Pdf::loadView('containers.pdf', compact('container', 'isExport'));
        $filename = 'Orden-Entrada-Contenedor-' . $container->reference . '.pdf';
        return $pdf->download($filename);
    }

    public function print(Container $container)
    {
        if ($redirect = $this->denyIfContainerOutOfScope(Auth::user(), $container)) {
            return $redirect;
        }
        $container->load('products');
        $isExport = false; // Indicar que es para visualizar en navegador
        return view('containers.pdf', compact('container', 'isExport'));
    }

    /**
     * IDs de bodegas válidas como destino de un contenedor para el usuario actual.
     * Para cliente_funcionario: intersección de sus bodegas asignadas con las que reciben
     * contenedores. Para el resto (admin): todas las bodegas que reciben contenedores.
     *
     * @return array<int, int>
     */
    private function allowedWarehouseIdsForCreate($user): array
    {
        $recibenContenedores = Warehouse::getBodegasQueRecibenContenedores();

        if ($user->isClienteFuncionario()) {
            return array_values(array_intersect(
                array_map('intval', $recibenContenedores),
                $user->assignedWarehouseIds()
            ));
        }

        return array_map('intval', $recibenContenedores);
    }

    /**
     * Bloquea a un cliente_funcionario que intente operar un contenedor de una bodega
     * no asignada. Devuelve un RedirectResponse cuando debe bloquearse, o null si procede.
     */
    private function denyIfContainerOutOfScope($user, Container $container)
    {
        if ($user->isClienteFuncionario()
            && !in_array((int) $container->warehouse_id, $user->assignedWarehouseIds(), true)) {
            return redirect()->route('containers.index')
                ->with('error', 'No tienes acceso a contenedores de esa bodega.');
        }

        return null;
    }
}
