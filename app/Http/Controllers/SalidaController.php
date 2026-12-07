<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Salida;
use App\Models\Warehouse;
use App\Models\Product;
use App\Models\TransferOrder;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use iio\libmergepdf\Merger;

class SalidaController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response|\Illuminate\View\View
     */
    public function index()
    {
        $user = Auth::user();

        // Filtrar por bodega del usuario (excepto admin y funcionario que ven todas)
        if (in_array($user->rol, ['admin', 'funcionario'])) {
            $salidas = Salida::with(['warehouse', 'products'])->orderByDesc('fecha')->paginate(10);
        } elseif ($user->rol === 'funcionario') {
        } elseif ($user->isCliente()) {
            // Clientes ven salidas solo de sus bodegas asignadas
            $bodegasAsignadas = $user->almacenes()->get();
            $bodegasAsignadasIds = $bodegasAsignadas->pluck('id')->toArray();
            if (empty($bodegasAsignadasIds)) {
                $bodegasAsignadasIds = [];
            }
            $salidas = Salida::with(['warehouse', 'products'])
                ->whereIn('warehouse_id', $bodegasAsignadasIds)
                ->orderByDesc('fecha')
                ->paginate(10);
        } else {
            $salidas = Salida::with(['warehouse', 'products'])
                ->where('warehouse_id', $user->almacen_id)
                ->orderByDesc('fecha')
                ->paginate(10);
        }

        return view('salidas.index', compact('salidas'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response|\Illuminate\View\View
     */
    public function create()
    {
        $user = Auth::user();

        // Obtener productos de la bodega del usuario
        if (in_array($user->rol, ['admin', 'funcionario'])) {
            // Admin y funcionario pueden crear salidas en cualquier bodega
            $products = Product::with('containers')
                ->where('stock', '>', 0)
                ->orderBy('nombre')
                ->get();
            $warehouses = Warehouse::orderBy('nombre')->get();
        } elseif ($user->rol === 'funcionario') {
            // Este bloque ya no se ejecutará, pero lo dejamos por si acaso
            $bodegasBuenaventuraIds = Warehouse::getBodegasBuenaventuraIds();
            $products = Product::with('containers')
                ->whereIn('almacen_id', $bodegasBuenaventuraIds)
                ->where('stock', '>', 0)
                ->orderBy('nombre')
                ->get();
            $warehouses = Warehouse::getBodegasBuenaventura();
        } elseif ($user->isCliente()) {
            // Clientes pueden crear salidas solo de sus bodegas asignadas (excluyendo Buenaventura)
            $bodegasAsignadas = $user->almacenes()->get();
            $bodegasBuenaventuraIds = Warehouse::getBodegasBuenaventuraIds();

            // Filtrar bodegas asignadas excluyendo las de Buenaventura
            $bodegasParaSalidas = $bodegasAsignadas->reject(function ($bodega) use ($bodegasBuenaventuraIds) {
                return in_array($bodega->id, $bodegasBuenaventuraIds);
            });

            $bodegasParaSalidasIds = $bodegasParaSalidas->pluck('id')->toArray();

            if (!empty($bodegasParaSalidasIds)) {
                $products = Product::with('containers')
                    ->whereIn('almacen_id', $bodegasParaSalidasIds)
                    ->where('stock', '>', 0)
                    ->orderBy('nombre')
                    ->get();
            } else {
                $products = collect();
            }

            $warehouses = $bodegasParaSalidas->sortBy('nombre')->values();
        } else {
            $products = Product::with('containers')
                ->where('almacen_id', $user->almacen_id)
                ->where('stock', '>', 0)
                ->orderBy('nombre')
                ->get();
            $warehouses = collect([$user->almacen]);
        }

        $drivers = \App\Models\Driver::activeWithValidSocialSecurity()->orderBy('name')->get();
        return view('salidas.create', compact('products', 'warehouses', 'drivers'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response|\Illuminate\View\View
     */
    public function store(Request $request)
    {
        $this->splitContainerChoice($request);
        $user = Auth::user();

        $data = $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id',
            'fecha' => 'required|date',
            'a_nombre_de' => 'required|string|max:255',
            'nit_cedula' => 'required|string|max:255',
            'note' => 'nullable|string|max:500',
            'aprobo' => 'nullable|string|max:255',
            'ciudad_destino' => 'nullable|string|max:255',
            'use_external_driver' => 'nullable|boolean',
            'driver_id' => 'nullable|exists:drivers,id',
            'external_driver_name' => 'nullable|required_if:use_external_driver,1|string|max:255',
            'external_driver_identity' => 'nullable|required_if:use_external_driver,1|string|max:50',
            'external_driver_plate' => 'nullable|required_if:use_external_driver,1|string|max:50',
            'external_driver_phone' => 'nullable|string|max:20',
            'products' => 'required|array|min:1',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.quantity' => 'required|integer|min:1',
            'products.*.container_id' => 'nullable|exists:containers,id',
            'products.*.sheets_per_box' => 'nullable|numeric|min:0',
        ]);

        // Validar que el usuario tenga permiso para esta bodega
        if ($user->rol === 'admin') {
            // Admin puede crear salidas en cualquier bodega
        } elseif ($user->rol === 'funcionario') {
            // Funcionario puede crear salidas en cualquier bodega (como secretaria)
            // No hay restricciones
        } elseif ($user->isCliente()) {
            // Clientes solo pueden crear salidas en sus bodegas asignadas (excluyendo Buenaventura)
            $bodegasAsignadas = $user->almacenes()->get();
            $bodegasBuenaventuraIds = Warehouse::getBodegasBuenaventuraIds();

            // Filtrar bodegas asignadas excluyendo las de Buenaventura
            $bodegasParaSalidas = $bodegasAsignadas->reject(function ($bodega) use ($bodegasBuenaventuraIds) {
                return in_array($bodega->id, $bodegasBuenaventuraIds);
            });

            $bodegasParaSalidasIds = $bodegasParaSalidas->pluck('id')->toArray();

            if (!in_array($data['warehouse_id'], $bodegasParaSalidasIds)) {
                return back()->with('error', 'Solo puedes crear salidas en tus bodegas asignadas (no incluye bodegas de Buenaventura).')->withInput();
            }
        } else {
            // Otros roles solo pueden crear salidas en su bodega
            if ($data['warehouse_id'] != $user->almacen_id) {
                return back()->with('error', 'No tienes permiso para crear salidas en esta bodega.')->withInput();
            }
        }

        DB::beginTransaction();
        try {
            $warehouse = Warehouse::findOrFail($data['warehouse_id']);
            $bodegasQueRecibenContenedores = Warehouse::getBodegasQueRecibenContenedores();
            $productsToAttach = [];

            // Validar cada producto y calcular stock real
            foreach ($data['products'] as $index => $productData) {
                // Los productos son globales (almacen_id es null)
                $product = Product::where('id', $productData['product_id'])
                    ->whereNull('almacen_id')
                    ->first();

                if (!$product) {
                    DB::rollBack();
                    return back()->with('error', "Producto #" . ($index + 1) . ": El producto seleccionado no existe.")->withInput();
                }

                // Validar que para bodegas de Buenaventura solo se permitan productos tipo "caja"
                $bodegasBuenaventuraIds = Warehouse::getBodegasBuenaventuraIds();
                if (in_array($data['warehouse_id'], $bodegasBuenaventuraIds) && $product->tipo_medida !== 'caja') {
                    DB::rollBack();
                    return back()->with('error', "Producto #" . ($index + 1) . " ({$product->nombre}): Las bodegas de Buenaventura solo pueden dar salida a productos medidos en cajas.")->withInput();
                }

                // Calcular stock real de la bodega
                $stock = 0;
                $containerId = null;
                $chosenSpb = null;   // láminas por caja elegidas (cajas de 41, de 33…)
                $singleSize = true;  // el producto viene en un solo tamaño de caja en ese contenedor

                if (in_array($data['warehouse_id'], $bodegasQueRecibenContenedores)) {
                    // Bodega que recibe contenedores: stock desde container_product
                    // Si el usuario eligió un contenedor específico, filtrar por ese
                    $chosenContainerId = !empty($productData['container_id']) ? (int) $productData['container_id'] : null;

                    $cpQuery = DB::table('container_product')
                        ->join('containers', 'container_product.container_id', '=', 'containers.id')
                        ->where('container_product.product_id', $product->id)
                        ->where('containers.warehouse_id', $data['warehouse_id'])
                        ->where('container_product.boxes', '>', 0)
                        ->select('container_product.container_id', 'container_product.boxes', 'container_product.sheets_per_box');

                    if ($chosenContainerId) {
                        $cpQuery->where('container_product.container_id', $chosenContainerId);
                    }
                    // Un contenedor puede traer el mismo producto en cajas de 41 y de 33: se filtra por el tamaño elegido.
                    if ($chosenContainerId && isset($productData['sheets_per_box']) && $productData['sheets_per_box'] !== '' && $productData['sheets_per_box'] !== null) {
                        $chosenSpb = round((float) $productData['sheets_per_box'], 2);
                        $singleSize = (clone $cpQuery)->distinct()->count('container_product.sheets_per_box') <= 1;
                        $cpQuery->whereRaw('ABS(container_product.sheets_per_box - ?) < 0.001', [$chosenSpb]);
                    }

                    $containerProducts = $cpQuery->get();

                    // Sumar stock (del contenedor elegido o de todos si no se eligió)
                    foreach ($containerProducts as $cp) {
                        $stock += ($cp->boxes ?? 0) * ($cp->sheets_per_box ?? 0);
                    }

                    // El contenedor SOLO se registra si el usuario lo eligió (FR-024).
                    // Antes se tomaba el de la primera fila devuelta por una consulta
                    // sin ORDER BY, es decir, un contenedor arbitrario según el orden
                    // interno de MySQL. Ahora queda null y la trazabilidad lo muestra
                    // como "sin contenedor", que es lo que realmente ocurrió.
                    if ($chosenContainerId) {
                        $containerId = $chosenContainerId;
                    }

                    // Descontar salidas existentes (filtradas por contenedor si aplica)
                    $salidasQuery = DB::table('salida_products')
                        ->join('salidas', 'salida_products.salida_id', '=', 'salidas.id')
                        ->where('salidas.warehouse_id', $data['warehouse_id'])
                        ->where('salida_products.product_id', $product->id);

                    if ($chosenContainerId) {
                        $salidasQuery->where('salida_products.container_id', $chosenContainerId);
                    }
                    if ($chosenSpb !== null) {
                        $salidasQuery->where(function ($w) use ($chosenSpb, $singleSize) {
                            $w->whereRaw('ABS(salida_products.sheets_per_box - ?) < 0.001', [$chosenSpb]);
                            if ($singleSize) {
                                $w->orWhereNull('salida_products.sheets_per_box'); // salidas de antes, sin tamaño guardado
                            }
                        });
                    }

                    foreach ($salidasQuery->select('salida_products.quantity')->get() as $sp) {
                        $stock -= $sp->quantity;
                    }
                } else {
                    // Otra bodega: stock desde transferencias recibidas menos salidas
                    // Usar consulta directa a la tabla pivot para obtener container_id
                    $receivedQuantities = DB::table('transfer_order_products')
                        ->join('transfer_orders', 'transfer_order_products.transfer_order_id', '=', 'transfer_orders.id')
                        ->where('transfer_orders.status', 'recibido')
                        ->where('transfer_orders.warehouse_to_id', $data['warehouse_id'])
                        ->where('transfer_order_products.product_id', $product->id)
                        ->select('transfer_order_products.quantity', 'transfer_order_products.good_sheets', 'transfer_order_products.bad_sheets', 'transfer_order_products.container_id', 'transfer_orders.id as transfer_id')
                        ->get();

                    foreach ($receivedQuantities as $received) {
                        // Usar good_sheets si está disponible, sino usar quantity (para compatibilidad)
                        if ($received->good_sheets !== null) {
                            // Ya está en láminas buenas
                            $stock += $received->good_sheets;
                        } else {
                            // Transferencia antigua sin good_sheets
                            $quantity = $received->quantity;
                            // Si es tipo caja, convertir a unidades
                            if ($product->tipo_medida === 'caja' && $product->unidades_por_caja > 0) {
                                $quantity = round($quantity * $product->unidades_por_caja, 2);
                            }
                            $stock += $quantity;
                        }
                        // Antes se heredaba aquí el container_id de la primera
                        // transferencia recibida que tuviera uno, lo que atribuía a la
                        // salida un contenedor que el usuario nunca eligió. Se deja en
                        // null salvo elección explícita (FR-024).
                    }

                    // Descontar salidas existentes
                    $salidas = Salida::where('warehouse_id', $data['warehouse_id'])
                        ->whereHas('products', function ($query) use ($product) {
                            $query->where('products.id', $product->id);
                        })
                        ->with([
                            'products' => function ($query) use ($product) {
                                $query->where('products.id', $product->id)->withPivot('quantity');
                            }
                        ])
                        ->get();

                    foreach ($salidas as $salida) {
                        foreach ($salida->products as $productInSalida) {
                            $quantity = $productInSalida->pivot->quantity;
                            $stock -= $quantity;
                        }
                    }
                }

                // Determinar si la bodega es de Buenaventura
                $bodegasBuenaventuraIds = Warehouse::getBodegasBuenaventuraIds();
                $isBuenaventura = in_array($data['warehouse_id'], $bodegasBuenaventuraIds);

                // Láminas por caja del contenedor elegido (36, 41, …); si no hay, la del producto.
                $perBox = $chosenSpb ?: $product->sheetsPerBoxFor($containerId);

                // Convertir cantidad según el tipo de bodega
                $quantity = $productData['quantity'];
                if ($isBuenaventura) {
                    // Para Buenaventura: la cantidad viene en cajas, convertir a láminas
                    if ($product->tipo_medida === 'caja' && $perBox > 0) {
                        $quantity = round($quantity * $perBox, 2);
                    }
                }
                // Para otras bodegas: la cantidad ya viene en láminas (unidades)

                // Validar stock suficiente
                if (round($stock, 2) < round($quantity, 2)) {
                    DB::rollBack();
                    // Mostrar stock disponible según el tipo de bodega
                    $laminasDisponibles = $stock;
                    if ($isBuenaventura && $product->tipo_medida === 'caja' && $perBox > 0) {
                        $cajasDisponibles = floor($stock / $perBox);
                        $cajasSolicitadas = $productData['quantity'];
                        return back()->with('error', "Producto #" . ($index + 1) . " ({$product->nombre}): Stock insuficiente. Disponible: {$cajasDisponibles} cajas ({$laminasDisponibles} láminas). Solicitado: {$cajasSolicitadas} cajas.")->withInput();
                    } else {
                        if ($product->tipo_medida === 'caja' && $perBox > 0) {
                            $cajasDisponibles = floor($stock / $perBox);
                            return back()->with('error', "Producto #" . ($index + 1) . " ({$product->nombre}): Stock insuficiente. Disponible: {$laminasDisponibles} láminas ({$cajasDisponibles} cajas). Solicitado: {$quantity} láminas.")->withInput();
                        } else {
                            return back()->with('error', "Producto #" . ($index + 1) . " ({$product->nombre}): Stock insuficiente. Disponible: {$laminasDisponibles} láminas. Solicitado: {$quantity} láminas.")->withInput();
                        }
                    }
                }

                $productsToAttach[] = [
                    'product_id' => $productData['product_id'],
                    'container_id' => $containerId, // Obtener el contenedor del producto
                    'sheets_per_box' => $containerId && $perBox > 0 ? $perBox : null,
                    'quantity' => $quantity, // Cantidad en láminas (unidades) - siempre se guarda en láminas
                ];
            }

            $useExternalDriver = !empty($data['use_external_driver']);
            $driverId = $useExternalDriver ? null : ($data['driver_id'] ?? null);

            // Crear la salida
            $salida = Salida::create([
                'warehouse_id' => $data['warehouse_id'],
                'user_id' => $user->id,
                'driver_id' => $driverId,
                'external_driver_name' => $useExternalDriver ? ($data['external_driver_name'] ?? null) : null,
                'external_driver_identity' => $useExternalDriver ? ($data['external_driver_identity'] ?? null) : null,
                'external_driver_plate' => $useExternalDriver ? ($data['external_driver_plate'] ?? null) : null,
                'external_driver_phone' => $useExternalDriver ? ($data['external_driver_phone'] ?? null) : null,
                'fecha' => $data['fecha'],
                'a_nombre_de' => $data['a_nombre_de'],
                'nit_cedula' => $data['nit_cedula'],
                'note' => $data['note'] ?? null,
                'aprobo' => $data['aprobo'] ?? null,
                'ciudad_destino' => $data['ciudad_destino'] ?? null,
            ]);

            // Asociar productos a la salida
            // El stock se calcula dinámicamente, así que solo necesitamos registrar la salida
            foreach ($productsToAttach as $index => $item) {
                try {
                    $product = Product::findOrFail($item['product_id']);

                    // Asociar el producto a la salida
                    // La cantidad ya está en láminas (unidades) para clientes y funcionarios
                    $pivotData = [
                        'quantity' => $item['quantity'], // Cantidad en láminas (unidades)
                        'container_id' => $item['container_id'],
                        'sheets_per_box' => $item['sheets_per_box'] ?? null,
                    ];

                    $salida->products()->attach($item['product_id'], $pivotData);

                    \Log::info('SALIDA store - producto asociado', [
                        'product_id' => $product->id,
                        'product_nombre' => $product->nombre,
                        'warehouse_id' => $data['warehouse_id'],
                        'quantity' => $item['quantity'],
                        'container_id' => $item['container_id']
                    ]);
                } catch (\Exception $e) {
                    DB::rollBack();
                    \Log::error('SALIDA store - error al procesar producto', [
                        'msg' => $e->getMessage(),
                        'product_id' => $item['product_id'],
                        'warehouse_id' => $data['warehouse_id'],
                        'index' => $index,
                        'trace' => $e->getTraceAsString()
                    ]);
                    return back()->with('error', $e->getMessage())->withInput();
                }
            }

            DB::commit();
            return redirect()->route('salidas.index')->with('success', 'Salida creada correctamente.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            \Log::error('SALIDA store - validación fallida', ['errors' => $e->errors()]);
            return back()->withErrors($e->errors())->withInput();
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('SALIDA store - exception', [
                'msg' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            $errorMessage = "Error al crear la salida: " . $e->getMessage();
            if (config('app.debug')) {
                $errorMessage .= " (Archivo: " . basename($e->getFile()) . ", Línea: " . $e->getLine() . ")";
            }
            return back()->with('error', $errorMessage)->withInput();
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Salida  $salida
     * @return \Illuminate\Http\Response|\Illuminate\View\View
     */
    public function show(Salida $salida)
    {
        $user = Auth::user();

        // Validar que el usuario tenga acceso a esta salida
        if (in_array($user->rol, ['admin', 'funcionario'])) {
            // Admin y funcionario pueden ver todas las salidas
        } elseif ($user->rol === 'funcionario') {
        } elseif ($user->isCliente()) {
            // Clientes solo pueden ver salidas de sus bodegas asignadas
            $bodegasAsignadas = $user->almacenes()->get();
            $bodegasAsignadasIds = $bodegasAsignadas->pluck('id')->toArray();
            if (!in_array($salida->warehouse_id, $bodegasAsignadasIds)) {
                return redirect()->route('salidas.index')->with('error', 'No tienes permiso para ver esta salida.');
            }
        } else {
            // Otros roles solo pueden ver salidas de su bodega
            if ($salida->warehouse_id != $user->almacen_id) {
                return redirect()->route('salidas.index')->with('error', 'No tienes permiso para ver esta salida.');
            }
        }

        $salida->load(['warehouse', 'products']);

        return view('salidas.show', compact('salida'));
    }

    /**
     * Export PDF
     */
    public function export(Salida $salida)
    {
        $user = Auth::user();

        // Validar que el usuario tenga acceso a esta salida
        if (in_array($user->rol, ['admin', 'funcionario'])) {
            // Admin y funcionario pueden descargar todas las salidas
        } elseif ($user->isCliente()) {
            // Clientes solo pueden descargar salidas de sus bodegas asignadas
            $bodegasAsignadas = $user->almacenes()->get();
            $bodegasAsignadasIds = $bodegasAsignadas->pluck('id')->toArray();
            if (!in_array($salida->warehouse_id, $bodegasAsignadasIds)) {
                return redirect()->route('salidas.index')->with('error', 'No tienes permiso para descargar esta salida.');
            }
        } else {
            // Otros roles solo pueden descargar salidas de su bodega
            if ($salida->warehouse_id != $user->almacen_id) {
                return redirect()->route('salidas.index')->with('error', 'No tienes permiso para descargar esta salida.');
            }
        }

        $salida->load([
            'warehouse',
            'products' => function ($query) {
                $query->withPivot('quantity', 'container_id', 'sheets_per_box');
            },
            'user',
            'driver'
        ]);

        $isExport = true;
        $currentUser = $user;

        // Generar el PDF de salida
        $pdf = Pdf::loadView('salidas.pdf', compact('salida', 'isExport', 'currentUser'));

        // Crear directorio temporal si no existe
        $tempDir = storage_path('app/temp_pdfs');
        if (!\Illuminate\Support\Facades\File::exists($tempDir)) {
            \Illuminate\Support\Facades\File::makeDirectory($tempDir, 0755, true);
        }

        // Guardar el PDF de salida temporalmente
        $salidaPdfPath = $tempDir . '/salida_' . $salida->id . '_' . time() . '.pdf';
        file_put_contents($salidaPdfPath, $pdf->output());

        // Verificar si el conductor tiene PDF de seguridad social
        $socialSecurityPdfPath = null;
        if ($salida->driver && $salida->driver->social_security_pdf) {
            $fullPath = storage_path('app/public/' . $salida->driver->social_security_pdf);
            if (\Illuminate\Support\Facades\File::exists($fullPath) && filesize($fullPath) > 0) {
                $socialSecurityPdfPath = $fullPath;
            }
        }

        // Si hay PDF de seguridad social, unirlo al PDF de salida
        if ($socialSecurityPdfPath) {
            try {
                $merger = new \iio\libmergepdf\Merger();
                $merger->addFile($salidaPdfPath);
                $merger->addFile(\App\Support\PdfCompat::readable($socialSecurityPdfPath));

                $mergedPdfOutput = $merger->merge();
                $filename = 'Salida-' . $salida->salida_number . '.pdf';

                // Limpiar archivo temporal
                @unlink($salidaPdfPath);

                return response($mergedPdfOutput)
                    ->header('Content-Type', 'application/pdf')
                    ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
            } catch (\Exception $e) {
                // Si falla la unión, descargar el PDF de salida original
                @unlink($salidaPdfPath);
                $filename = 'Salida-' . $salida->salida_number . '.pdf';
                return $pdf->download($filename);
            }
        }

        // Si no hay PDF de seguridad social, descargar el original
        @unlink($salidaPdfPath);
        $filename = 'Salida-' . $salida->salida_number . '.pdf';
        return $pdf->download($filename);
    }

    /**
     * Print PDF
     */
    public function print(Salida $salida)
    {
        try {
            $user = Auth::user();

            if (!$user) {
                return redirect()->route('login');
            }

            // Validar que el usuario tenga acceso a esta salida
            if (in_array($user->rol, ['admin', 'funcionario'])) {
                // Admin y funcionario pueden imprimir todas las salidas
            } elseif ($user->isCliente()) {
                // Clientes solo pueden imprimir salidas de sus bodegas asignadas
                $bodegasAsignadas = $user->almacenes()->get();
                $bodegasAsignadasIds = $bodegasAsignadas->pluck('id')->toArray();
                if (!in_array($salida->warehouse_id, $bodegasAsignadasIds)) {
                    return redirect()->route('salidas.index')->with('error', 'No tienes permiso para ver esta salida.');
                }
            } else {
                // Otros roles solo pueden imprimir salidas de su bodega
                if ($salida->warehouse_id != $user->almacen_id) {
                    return redirect()->route('salidas.index')->with('error', 'No tienes permiso para ver esta salida.');
                }
            }

            $salida->load([
                'warehouse',
                'products' => function ($query) {
                    $query->withPivot('quantity', 'container_id', 'sheets_per_box');
                },
                'user',
                'driver'
            ]);

            $isExport = false;
            $currentUser = $user;
            return view('salidas.pdf', compact('salida', 'isExport', 'currentUser'));
        } catch (\Exception $e) {
            \Log::error('SALIDA print - Error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'salida_id' => $salida->id ?? null
            ]);
            return redirect()->route('salidas.index')->with('error', 'Error al cargar la salida: ' . $e->getMessage());
        }
    }

    /**
     * Show the form for editing the specified resource.
     * Solo admin puede editar salidas.
     *
     * @param  \App\Models\Salida  $salida
     * @return \Illuminate\Http\Response|\Illuminate\View\View
     */
    public function edit(Salida $salida)
    {
        $user = Auth::user();

        if ($user->rol !== 'admin') {
            return redirect()->route('salidas.index')->with('error', 'No tienes permiso para editar salidas.');
        }

        $salida->load([
            'warehouse',
            'products' => function ($q) {
                $q->withPivot('quantity', 'container_id', 'sheets_per_box');
            },
            'driver',
        ]);

        $warehouses = Warehouse::orderBy('nombre')->get();
        $products = \App\Models\Product::with('containers')
            ->whereNull('almacen_id')
            ->orderBy('nombre')
            ->get();
        $drivers = \App\Models\Driver::activeWithValidSocialSecurity()->orderBy('name')->get();
        $bodegasBuenaventuraIds = Warehouse::getBodegasBuenaventuraIds();

        return view('salidas.edit', compact('salida', 'warehouses', 'products', 'drivers', 'bodegasBuenaventuraIds'));
    }

    /**
     * Update the specified resource in storage.
     * Solo admin puede actualizar salidas.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Salida  $salida
     * @return \Illuminate\Http\Response|\Illuminate\View\View
     */
    public function update(Request $request, Salida $salida)
    {
        $this->splitContainerChoice($request);
        $user = Auth::user();

        if ($user->rol !== 'admin') {
            return redirect()->route('salidas.index')->with('error', 'No tienes permiso para editar salidas.');
        }

        $data = $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id',
            'fecha' => 'required|date',
            'a_nombre_de' => 'required|string|max:255',
            'nit_cedula' => 'required|string|max:255',
            'note' => 'nullable|string|max:500',
            'aprobo' => 'nullable|string|max:255',
            'ciudad_destino' => 'nullable|string|max:255',
            'use_external_driver' => 'nullable|boolean',
            'driver_id' => 'nullable|exists:drivers,id',
            'external_driver_name' => 'nullable|required_if:use_external_driver,1|string|max:255',
            'external_driver_identity' => 'nullable|required_if:use_external_driver,1|string|max:50',
            'external_driver_plate' => 'nullable|required_if:use_external_driver,1|string|max:50',
            'external_driver_phone' => 'nullable|string|max:20',
            'products' => 'required|array|min:1',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.quantity' => 'required|integer|min:1',
            'products.*.container_id' => 'nullable|exists:containers,id',
            'products.*.sheets_per_box' => 'nullable|numeric|min:0',
        ]);

        DB::beginTransaction();
        try {
            $warehouse = Warehouse::findOrFail($data['warehouse_id']);
            $bodegasQueRecibenContenedores = Warehouse::getBodegasQueRecibenContenedores();
            $bodegasBuenaventuraIds = Warehouse::getBodegasBuenaventuraIds();
            $isBuenaventura = in_array($data['warehouse_id'], $bodegasBuenaventuraIds);

            $productsToAttach = [];

            foreach ($data['products'] as $index => $productData) {
                $product = \App\Models\Product::where('id', $productData['product_id'])
                    ->whereNull('almacen_id')
                    ->first();

                if (!$product) {
                    DB::rollBack();
                    return back()->with('error', "Producto #" . ($index + 1) . ": El producto seleccionado no existe.")->withInput();
                }

                // Validar que para bodegas de Buenaventura solo se permitan productos tipo "caja"
                if ($isBuenaventura && $product->tipo_medida !== 'caja') {
                    DB::rollBack();
                    return back()->with('error', "Producto #" . ($index + 1) . " ({$product->nombre}): Las bodegas de Buenaventura solo pueden dar salida a productos medidos en cajas.")->withInput();
                }

                $stock = 0;
                $containerId = null;
                $chosenSpb = null;   // láminas por caja elegidas (cajas de 41, de 33…)
                $singleSize = true;  // el producto viene en un solo tamaño de caja en ese contenedor

                if (in_array($data['warehouse_id'], $bodegasQueRecibenContenedores)) {
                    $chosenContainerId = !empty($productData['container_id']) ? (int) $productData['container_id'] : null;

                    $cpQuery = DB::table('container_product')
                        ->join('containers', 'container_product.container_id', '=', 'containers.id')
                        ->where('container_product.product_id', $product->id)
                        ->where('containers.warehouse_id', $data['warehouse_id'])
                        ->where('container_product.boxes', '>', 0)
                        ->select('container_product.container_id', 'container_product.boxes', 'container_product.sheets_per_box');

                    if ($chosenContainerId) {
                        $cpQuery->where('container_product.container_id', $chosenContainerId);
                    }
                    // Un contenedor puede traer el mismo producto en cajas de 41 y de 33: se filtra por el tamaño elegido.
                    if ($chosenContainerId && isset($productData['sheets_per_box']) && $productData['sheets_per_box'] !== '' && $productData['sheets_per_box'] !== null) {
                        $chosenSpb = round((float) $productData['sheets_per_box'], 2);
                        $singleSize = (clone $cpQuery)->distinct()->count('container_product.sheets_per_box') <= 1;
                        $cpQuery->whereRaw('ABS(container_product.sheets_per_box - ?) < 0.001', [$chosenSpb]);
                    }

                    foreach ($cpQuery->get() as $cp) {
                        $stock += ($cp->boxes ?? 0) * ($cp->sheets_per_box ?? 0);
                        if ($containerId === null) {
                            $containerId = $cp->container_id;
                        }
                    }

                    if ($chosenContainerId) {
                        $containerId = $chosenContainerId;
                    }

                    // Descontar salidas existentes EXCEPTO la salida actual que se está editando
                    $salidasQuery = DB::table('salida_products')
                        ->join('salidas', 'salida_products.salida_id', '=', 'salidas.id')
                        ->where('salidas.warehouse_id', $data['warehouse_id'])
                        ->where('salida_products.product_id', $product->id)
                        ->where('salidas.id', '!=', $salida->id); // Excluir la salida actual

                    if ($chosenContainerId) {
                        $salidasQuery->where('salida_products.container_id', $chosenContainerId);
                    }
                    if ($chosenSpb !== null) {
                        $salidasQuery->where(function ($w) use ($chosenSpb, $singleSize) {
                            $w->whereRaw('ABS(salida_products.sheets_per_box - ?) < 0.001', [$chosenSpb]);
                            if ($singleSize) {
                                $w->orWhereNull('salida_products.sheets_per_box'); // salidas de antes, sin tamaño guardado
                            }
                        });
                    }

                    foreach ($salidasQuery->select('salida_products.quantity')->get() as $sp) {
                        $stock -= $sp->quantity;
                    }
                } else {
                    $receivedQuantities = DB::table('transfer_order_products')
                        ->join('transfer_orders', 'transfer_order_products.transfer_order_id', '=', 'transfer_orders.id')
                        ->where('transfer_orders.status', 'recibido')
                        ->where('transfer_orders.warehouse_to_id', $data['warehouse_id'])
                        ->where('transfer_order_products.product_id', $product->id)
                        ->select('transfer_order_products.quantity', 'transfer_order_products.good_sheets', 'transfer_order_products.container_id')
                        ->get();

                    foreach ($receivedQuantities as $received) {
                        if ($received->good_sheets !== null) {
                            $stock += $received->good_sheets;
                        } else {
                            $qty = $received->quantity;
                            if ($product->tipo_medida === 'caja' && $product->unidades_por_caja > 0) {
                                $qty = $qty * $product->unidades_por_caja;
                            }
                            $stock += $qty;
                        }
                        if ($containerId === null && $received->container_id) {
                            $containerId = $received->container_id;
                        }
                    }

                    // Descontar salidas existentes EXCEPTO la actual
                    $salidasQuantities = DB::table('salida_products')
                        ->join('salidas', 'salida_products.salida_id', '=', 'salidas.id')
                        ->where('salidas.warehouse_id', $data['warehouse_id'])
                        ->where('salida_products.product_id', $product->id)
                        ->where('salidas.id', '!=', $salida->id) // Excluir la salida actual
                        ->select('salida_products.quantity')
                        ->get();

                    foreach ($salidasQuantities as $sq) {
                        $stock -= $sq->quantity;
                    }
                }

                // Láminas por caja del contenedor elegido (36, 41, …); si no hay, la del producto.
                $perBox = $chosenSpb ?: $product->sheetsPerBoxFor($containerId);

                // Convertir cantidad según el tipo de bodega
                $quantity = $productData['quantity'];
                if ($isBuenaventura) {
                    if ($product->tipo_medida === 'caja' && $perBox > 0) {
                        $quantity = round($quantity * $perBox, 2);
                    }
                }

                // Validar stock suficiente
                if (round($stock, 2) < round($quantity, 2)) {
                    DB::rollBack();
                    $laminasDisponibles = $stock;
                    if ($isBuenaventura && $product->tipo_medida === 'caja' && $perBox > 0) {
                        $cajasDisponibles = floor($stock / $perBox);
                        $cajasSolicitadas = $productData['quantity'];
                        return back()->with('error', "Producto #" . ($index + 1) . " ({$product->nombre}): Stock insuficiente. Disponible: {$cajasDisponibles} cajas ({$laminasDisponibles} láminas). Solicitado: {$cajasSolicitadas} cajas.")->withInput();
                    } else {
                        if ($product->tipo_medida === 'caja' && $perBox > 0) {
                            $cajasDisponibles = floor($stock / $perBox);
                            return back()->with('error', "Producto #" . ($index + 1) . " ({$product->nombre}): Stock insuficiente. Disponible: {$laminasDisponibles} láminas ({$cajasDisponibles} cajas). Solicitado: {$quantity} láminas.")->withInput();
                        } else {
                            return back()->with('error', "Producto #" . ($index + 1) . " ({$product->nombre}): Stock insuficiente. Disponible: {$laminasDisponibles} láminas. Solicitado: {$quantity} láminas.")->withInput();
                        }
                    }
                }

                $productsToAttach[] = [
                    'product_id' => $productData['product_id'],
                    'container_id' => $containerId,
                    'sheets_per_box' => $containerId && $perBox > 0 ? $perBox : null,
                    'quantity' => $quantity,
                ];
            }

            $useExternalDriver = !empty($data['use_external_driver']);
            $driverId = $useExternalDriver ? null : ($data['driver_id'] ?? null);

            // Actualizar los campos de la salida
            $salida->update([
                'warehouse_id' => $data['warehouse_id'],
                'driver_id' => $driverId,
                'external_driver_name' => $useExternalDriver ? ($data['external_driver_name'] ?? null) : null,
                'external_driver_identity' => $useExternalDriver ? ($data['external_driver_identity'] ?? null) : null,
                'external_driver_plate' => $useExternalDriver ? ($data['external_driver_plate'] ?? null) : null,
                'external_driver_phone' => $useExternalDriver ? ($data['external_driver_phone'] ?? null) : null,
                'fecha' => $data['fecha'],
                'a_nombre_de' => $data['a_nombre_de'],
                'nit_cedula' => $data['nit_cedula'],
                'note' => $data['note'] ?? null,
                'aprobo' => $data['aprobo'] ?? null,
                'ciudad_destino' => $data['ciudad_destino'] ?? null,
            ]);

            // Reemplazar los productos de la salida (detach todos y volver a adjuntar)
            $salida->products()->detach();

            foreach ($productsToAttach as $item) {
                $salida->products()->attach($item['product_id'], [
                    'quantity' => $item['quantity'],
                    'container_id' => $item['container_id'],
                    'sheets_per_box' => $item['sheets_per_box'] ?? null,
                ]);
            }

            DB::commit();
            return redirect()->route('salidas.index')->with('success', 'Salida actualizada correctamente.');

        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            return back()->withErrors($e->errors())->withInput();
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('SALIDA update - exception', [
                'msg' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'salida_id' => $salida->id,
            ]);
            $errorMessage = "Error al actualizar la salida: " . $e->getMessage();
            if (config('app.debug')) {
                $errorMessage .= " (Archivo: " . basename($e->getFile()) . ", Línea: " . $e->getLine() . ")";
            }
            return back()->with('error', $errorMessage)->withInput();
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Salida  $salida
     * @return \Illuminate\Http\Response|\Illuminate\View\View
     */
    public function destroy(Salida $salida)
    {
        $user = Auth::user();

        // Solo admin puede eliminar salidas
        if ($user->rol !== 'admin') {
            return redirect()->route('salidas.index')->with('error', 'No tienes permiso para eliminar salidas.');
        }

        DB::beginTransaction();
        try {
            // El stock se calcula dinámicamente, así que solo necesitamos eliminar la salida
            // No necesitamos restaurar stock porque se calcula desde transferencias recibidas menos salidas
            $salida->delete();

            DB::commit();
            return redirect()->route('salidas.index')->with('success', 'Salida eliminada correctamente.');

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('SALIDA destroy - Error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'salida_id' => $salida->id ?? null
            ]);
            return back()->with('error', "Error al eliminar la salida: " . $e->getMessage());
        }
    }

    /**
     * Obtener productos disponibles en una bodega específica para salidas
     */
    public function getProductsForWarehouse(Request $request, $warehouseId)
    {
        $user = Auth::user();
        // Al editar una salida, su mercancía cuenta como disponible: vuelve a bodega hasta que se guarde.
        $editSalidaId = $user->rol === 'admin' ? (int) $request->query('for_edit_salida_id') : 0;
        $warehouse = Warehouse::findOrFail($warehouseId);
        $bodegasQueRecibenContenedores = Warehouse::getBodegasQueRecibenContenedores();

        \Log::info('getProductsForWarehouse - Inicio', [
            'warehouse_id' => $warehouseId,
            'warehouse_name' => $warehouse->nombre,
            'user_id' => $user->id,
            'user_rol' => $user->rol
        ]);

        // Validar permisos según el rol
        if (in_array($user->rol, ['admin', 'funcionario'])) {
            // Admin y funcionario pueden ver productos de cualquier bodega
        } elseif ($user->rol === 'funcionario') {
        } elseif ($user->isCliente()) {
            // Clientes solo pueden ver productos de sus bodegas asignadas (excluyendo Buenaventura)
            $bodegasAsignadas = $user->almacenes()->get();
            $bodegasBuenaventuraIds = Warehouse::getBodegasBuenaventuraIds();

            // Filtrar bodegas asignadas excluyendo las de Buenaventura
            $bodegasParaSalidas = $bodegasAsignadas->reject(function ($bodega) use ($bodegasBuenaventuraIds) {
                return in_array($bodega->id, $bodegasBuenaventuraIds);
            });

            $bodegasParaSalidasIds = $bodegasParaSalidas->pluck('id')->toArray();

            \Log::info('getProductsForWarehouse - Cliente', [
                'bodegas_asignadas' => $bodegasAsignadas->pluck('id')->toArray(),
                'bodegas_para_salidas' => $bodegasParaSalidasIds,
                'warehouse_id' => $warehouseId
            ]);

            if (!in_array($warehouseId, $bodegasParaSalidasIds)) {
                \Log::warning('getProductsForWarehouse - Acceso denegado para cliente', ['warehouse_id' => $warehouseId]);
                return response()->json([], 403);
            }
        } elseif ($user->rol !== 'admin') {
            // Otros roles solo pueden ver productos de su bodega
            if ($warehouseId != $user->almacen_id) {
                \Log::warning('getProductsForWarehouse - Acceso denegado para rol', ['rol' => $user->rol, 'warehouse_id' => $warehouseId]);
                return response()->json([], 403);
            }
        }

        // Obtener todos los productos globales (sin almacen_id específico)
        $allProductsQuery = Product::whereNull('almacen_id');

        // Si la bodega es de Buenaventura, solo mostrar productos tipo "caja"
        $bodegasBuenaventuraIds = Warehouse::getBodegasBuenaventuraIds();
        if (in_array($warehouseId, $bodegasBuenaventuraIds)) {
            $allProductsQuery->where('tipo_medida', 'caja');
        }

        $allProducts = $allProductsQuery->orderBy('nombre')->get();

        \Log::info('getProductsForWarehouse - Productos encontrados', [
            'total_productos' => $allProducts->count(),
            'bodega_recibe_contenedores' => in_array($warehouseId, $bodegasQueRecibenContenedores),
            'bodega_buenaventura' => in_array($warehouseId, $bodegasBuenaventuraIds),
            'filtro_tipo_caja' => in_array($warehouseId, $bodegasBuenaventuraIds)
        ]);

        $productsWithStock = [];

        foreach ($allProducts as $product) {
            $stock = 0;

            if (in_array($warehouseId, $bodegasQueRecibenContenedores)) {
                // Bodega que recibe contenedores: stock desde container_product (igual que en store())
                $containerProducts = DB::table('container_product')
                    ->join('containers', 'container_product.container_id', '=', 'containers.id')
                    ->where('container_product.product_id', $product->id)
                    ->where('containers.warehouse_id', $warehouseId)
                    ->where('container_product.boxes', '>', 0)
                    ->select('container_product.container_id', 'container_product.boxes', 'container_product.sheets_per_box', 'containers.reference')
                    ->get();

                foreach ($containerProducts as $cp) {
                    $stock += ($cp->boxes ?? 0) * ($cp->sheets_per_box ?? 0);
                }

                // Descontar salidas existentes (mismo criterio que en store() para coherencia)
                $salidasQuantities = DB::table('salida_products')
                    ->join('salidas', 'salida_products.salida_id', '=', 'salidas.id')
                    ->where('salidas.warehouse_id', $warehouseId)
                    ->where('salidas.id', '!=', $editSalidaId)
                    ->where('salida_products.product_id', $product->id)
                    ->select('salida_products.quantity')
                    ->get();

                foreach ($salidasQuantities as $salida) {
                    $stock -= $salida->quantity;
                }
            } else {
                // Otra bodega: stock desde transferencias recibidas menos salidas
                // Usar consulta directa a la tabla pivot para mayor confiabilidad
                $receivedQuantities = DB::table('transfer_order_products')
                    ->join('transfer_orders', 'transfer_order_products.transfer_order_id', '=', 'transfer_orders.id')
                    ->where('transfer_orders.status', 'recibido')
                    ->where('transfer_orders.warehouse_to_id', $warehouseId)
                    ->where('transfer_order_products.product_id', $product->id)
                    ->select('transfer_order_products.quantity', 'transfer_order_products.good_sheets', 'transfer_order_products.bad_sheets', 'transfer_orders.id as transfer_id', 'transfer_orders.order_number')
                    ->get();

                \Log::info('getProductsForWarehouse - Transferencias recibidas (consulta directa)', [
                    'product_id' => $product->id,
                    'product_nombre' => $product->nombre,
                    'warehouse_id' => $warehouseId,
                    'transferencias_count' => $receivedQuantities->count(),
                    'transferencias' => $receivedQuantities->map(function ($t) {
                        return [
                            'transfer_id' => $t->transfer_id,
                            'order_number' => $t->order_number,
                            'quantity' => $t->quantity,
                            'good_sheets' => $t->good_sheets
                        ];
                    })->toArray()
                ]);

                // Sumar cantidades recibidas (solo las láminas buenas)
                foreach ($receivedQuantities as $received) {
                    // Usar good_sheets si está disponible, sino usar quantity (para compatibilidad)
                    $quantity = null;
                    if ($received->good_sheets !== null) {
                        // Ya está en láminas buenas
                        $stock += $received->good_sheets;
                        $quantity = $received->good_sheets; // Para el log
                    } else {
                        // Transferencia antigua sin good_sheets
                        $quantity = $received->quantity;
                        // Si es tipo caja, convertir a unidades
                        if ($product->tipo_medida === 'caja' && $product->unidades_por_caja > 0) {
                            $quantity = round($quantity * $product->unidades_por_caja, 2);
                        }
                        $stock += $quantity;
                    }

                    \Log::info('getProductsForWarehouse - Transferencia procesada', [
                        'transfer_id' => $received->transfer_id,
                        'transfer_order_number' => $received->order_number,
                        'product_id' => $product->id,
                        'quantity_original' => $received->quantity,
                        'good_sheets' => $received->good_sheets,
                        'quantity_en_unidades' => $quantity,
                        'stock_acumulado' => $stock
                    ]);
                }

                // Descontar salidas usando consulta directa
                $salidasQuantities = DB::table('salida_products')
                    ->join('salidas', 'salida_products.salida_id', '=', 'salidas.id')
                    ->where('salidas.warehouse_id', $warehouseId)
                    ->where('salidas.id', '!=', $editSalidaId)
                    ->where('salida_products.product_id', $product->id)
                    ->select('salida_products.quantity', 'salidas.id as salida_id')
                    ->get();

                \Log::info('getProductsForWarehouse - Salidas encontradas (consulta directa)', [
                    'product_id' => $product->id,
                    'warehouse_id' => $warehouseId,
                    'salidas_count' => $salidasQuantities->count(),
                    'salidas' => $salidasQuantities->map(function ($s) {
                        return [
                            'salida_id' => $s->salida_id,
                            'quantity' => $s->quantity
                        ];
                    })->toArray()
                ]);

                foreach ($salidasQuantities as $salida) {
                    // Las salidas ya se guardan en láminas (unidades), no en cajas
                    $quantity = $salida->quantity;
                    $stock -= $quantity;

                    \Log::info('getProductsForWarehouse - Salida descontada', [
                        'salida_id' => $salida->salida_id,
                        'product_id' => $product->id,
                        'quantity_descontada' => $quantity,
                        'stock_restante' => $stock
                    ]);
                }
            }

            // Asegurarse de que el stock sea al menos 0 (no negativo)
            $finalStock = max(0, $stock);

            // Verificar si hay transferencias recibidas para este producto
            $hasReceivedTransfers = false;
            if (!in_array($warehouseId, $bodegasQueRecibenContenedores)) {
                $hasReceivedTransfers = DB::table('transfer_order_products')
                    ->join('transfer_orders', 'transfer_order_products.transfer_order_id', '=', 'transfer_orders.id')
                    ->where('transfer_orders.status', 'recibido')
                    ->where('transfer_orders.warehouse_to_id', $warehouseId)
                    ->where('transfer_order_products.product_id', $product->id)
                    ->exists();
            }

            \Log::info('getProductsForWarehouse - Resumen producto', [
                'product_id' => $product->id,
                'product_nombre' => $product->nombre,
                'product_codigo' => $product->codigo,
                'stock_calculado' => $stock,
                'stock_final' => $finalStock,
                'warehouse_id' => $warehouseId,
                'tipo_medida' => $product->tipo_medida,
                'unidades_por_caja' => $product->unidades_por_caja ?? 1,
                'has_received_transfers' => $hasReceivedTransfers
            ]);

            // Incluir productos con stock > 0
            // Si el stock es 0 pero hay transferencias recibidas, también incluirlo para diagnóstico
            // (esto ayuda a identificar problemas donde las salidas descontaron más de lo recibido)
            if ($finalStock > 0 || ($hasReceivedTransfers && $finalStock == 0)) {
                // Obtener contenedores del producto para esta bodega
                $containers = [];
                if (in_array($warehouseId, $bodegasQueRecibenContenedores)) {
                    // Bodegas que reciben contenedores: contenedores desde container_product
                    // Incluir stock individual por contenedor para el selector del frontend
                    $cpRows = DB::table('container_product')
                        ->join('containers', 'container_product.container_id', '=', 'containers.id')
                        ->where('container_product.product_id', $product->id)
                        ->where('containers.warehouse_id', $warehouseId)
                        ->where('container_product.boxes', '>', 0)
                        ->select('container_product.container_id', 'containers.reference', 'container_product.boxes', 'container_product.sheets_per_box')
                        ->get();
                    $sizesPerContainer = $cpRows->groupBy('container_id')->map->count();
                    foreach ($cpRows as $cpRow) {
                        // Stock del contenedor = cajas × láminas por caja - salidas de ese contenedor
                        $containerStock = ($cpRow->boxes ?? 0) * ($cpRow->sheets_per_box ?? 0);
                        $spb = (float) $cpRow->sheets_per_box;
                        $singleSize = $sizesPerContainer[$cpRow->container_id] <= 1;
                        $salidasContainer = DB::table('salida_products')
                            ->join('salidas', 'salida_products.salida_id', '=', 'salidas.id')
                            ->where('salidas.warehouse_id', $warehouseId)
                            ->where('salidas.id', '!=', $editSalidaId)
                            ->where('salida_products.product_id', $product->id)
                            ->where('salida_products.container_id', $cpRow->container_id)
                            ->where(function ($w) use ($spb, $singleSize) {
                                $w->whereRaw('ABS(salida_products.sheets_per_box - ?) < 0.001', [$spb]);
                                if ($singleSize) {
                                    $w->orWhereNull('salida_products.sheets_per_box');
                                }
                            })
                            ->sum('salida_products.quantity');
                        $containerStock = max(0, $containerStock - $salidasContainer);

                        $containers[] = [
                            'id' => $cpRow->container_id,
                            'reference' => $cpRow->reference,
                            'stock' => $containerStock,
                            'sheets_per_box' => $spb,
                            'key' => $cpRow->container_id . '|' . $spb,
                        ];
                    }
                } else {
                    // Otras bodegas: contenedores desde transferencias recibidas
                    $transfers = DB::table('transfer_order_products')
                        ->join('transfer_orders', 'transfer_order_products.transfer_order_id', '=', 'transfer_orders.id')
                        ->join('containers', 'transfer_order_products.container_id', '=', 'containers.id')
                        ->where('transfer_orders.status', 'recibido')
                        ->where('transfer_orders.warehouse_to_id', $warehouseId)
                        ->where('transfer_order_products.product_id', $product->id)
                        ->whereNotNull('transfer_order_products.container_id')
                        ->select('transfer_order_products.container_id', 'containers.reference', DB::raw('MAX(transfer_order_products.sheets_per_box) as sheets_per_box'))
                        ->groupBy('transfer_order_products.container_id', 'containers.reference')
                        ->get();
                    foreach ($transfers as $t) {
                        $containers[] = [
                            'id' => $t->container_id,
                            'reference' => $t->reference,
                            'sheets_per_box' => $t->sheets_per_box !== null ? (float) $t->sheets_per_box : null,
                        ];
                    }
                }

                $productsWithStock[] = [
                    'id' => $product->id,
                    'nombre' => $product->nombre,
                    'codigo' => $product->codigo,
                    'medidas' => $product->medidas ?? '',
                    'stock' => $finalStock,
                    'tipo_medida' => $product->tipo_medida,
                    'unidades_por_caja' => $product->unidades_por_caja ?? 1,
                    'containers' => $containers,
                ];

                if ($finalStock == 0 && $hasReceivedTransfers) {
                    \Log::warning('getProductsForWarehouse - Producto incluido con stock 0 pero tiene transferencias recibidas', [
                        'product_id' => $product->id,
                        'product_nombre' => $product->nombre,
                        'warehouse_id' => $warehouseId,
                        'stock_calculado' => $stock
                    ]);
                }
            } else {
                \Log::warning('getProductsForWarehouse - Producto excluido', [
                    'product_id' => $product->id,
                    'product_nombre' => $product->nombre,
                    'stock_calculado' => $stock,
                    'warehouse_id' => $warehouseId,
                    'has_received_transfers' => $hasReceivedTransfers
                ]);
            }
        }

        // Verificar transferencias recibidas para esta bodega (para debugging)
        $allReceivedTransfers = DB::table('transfer_orders')
            ->where('status', 'recibido')
            ->where('warehouse_to_id', $warehouseId)
            ->select('id', 'order_number', 'warehouse_to_id', 'status', 'date')
            ->get();

        $transferProducts = DB::table('transfer_order_products')
            ->join('transfer_orders', 'transfer_order_products.transfer_order_id', '=', 'transfer_orders.id')
            ->where('transfer_orders.status', 'recibido')
            ->where('transfer_orders.warehouse_to_id', $warehouseId)
            ->select('transfer_order_products.product_id', 'transfer_order_products.quantity', 'transfer_orders.id as transfer_id', 'transfer_orders.order_number')
            ->get();

        \Log::info('getProductsForWarehouse - Resultado final', [
            'productos_con_stock' => count($productsWithStock),
            'total_productos_globales' => $allProducts->count(),
            'warehouse_id' => $warehouseId,
            'warehouse_nombre' => $warehouse->nombre,
            'bodega_recibe_contenedores' => in_array($warehouseId, $bodegasQueRecibenContenedores),
            'transferencias_recibidas_count' => $allReceivedTransfers->count(),
            'transferencias_recibidas' => $allReceivedTransfers->map(function ($t) {
                return [
                    'id' => $t->id,
                    'order_number' => $t->order_number,
                    'date' => $t->date
                ];
            })->toArray(),
            'productos_en_transferencias' => $transferProducts->groupBy('product_id')->map(function ($group) {
                return [
                    'product_id' => $group->first()->product_id,
                    'total_quantity' => $group->sum('quantity'),
                    'transfers' => $group->map(function ($t) {
                        return [
                            'transfer_id' => $t->transfer_id,
                            'order_number' => $t->order_number,
                            'quantity' => $t->quantity
                        ];
                    })->toArray()
                ];
            })->values()->toArray(),
            'productos' => array_map(function ($p) {
                return [
                    'id' => $p['id'],
                    'nombre' => $p['nombre'],
                    'stock' => $p['stock']
                ];
            }, $productsWithStock)
        ]);

        return response()->json($productsWithStock);
    }
    /**
     * El selector manda "contenedor|láminas por caja" (ej. 115|33): se separa en
     * container_id y sheets_per_box antes de validar.
     */
    private function splitContainerChoice(Request $request): void
    {
        $products = $request->input('products');
        if (! is_array($products)) {
            return;
        }
        foreach ($products as $i => $item) {
            $choice = is_array($item) ? (string) ($item['container_id'] ?? '') : '';
            if (strpos($choice, '|') !== false) {
                [$containerId, $perBox] = explode('|', $choice, 2);
                $products[$i]['container_id'] = $containerId;
                $products[$i]['sheets_per_box'] = $perBox;
            }
        }
        $request->merge(['products' => $products]);
    }
}
