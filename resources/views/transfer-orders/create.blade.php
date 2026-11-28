@extends('layouts.app')

@section('content')
    <style>
        body .form-bg {
            font-family: Arial, sans-serif;
            background: #eef2f7;
            display: flex;
            justify-content: center;
            padding-top: 40px;
            padding-bottom: 40px;
            min-height: 87vh;
        }

        .form-container {
            background: white;
            width: 700px;
            max-width: 95%;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12);
            margin: auto;
        }

        .form-container h2 {
            margin-top: 0;
            font-size: 20px;
            color: #222;
            margin-bottom: 18px;
            font-weight: 700;
        }

        .form-container label {
            display: block;
            margin-bottom: 4px;
            font-weight: bold;
            color: #333;
            text-align: left;
            max-width: none;
        }

        .form-container input,
        .form-container textarea,
        .form-container select {
            display: block;
            width: 100%;
            padding: 10px 16px;
            border: 1px solid #ccc;
            border-radius: 6px;
            margin-bottom: 14px;
            font-size: 14px;
            background: #f8fafc;
            transition: box-shadow .15s, border-color .15s;
            box-sizing: border-box;
        }

        .form-container input:focus,
        .form-container textarea:focus,
        .form-container select:focus {
            border-color: var(--ei-primary);
            outline: none;
            box-shadow: 0 0 4px rgba(74, 138, 244, 0.14);
            background: #fff;
        }

        .actions {
            display: flex;
            justify-content: space-between;
            margin-top: 20px;
        }

        .btn-cancel {
            background: transparent;
            border: none;
            color: var(--ei-primary);
            font-size: 15px;
            cursor: pointer;
            text-decoration: underline;
            font-weight: 500;
        }

        .btn-save {
            background: var(--ei-primary);
            color: white;
            border: none;
            padding: 10px 18px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
            font-size: 15px;
        }

        .btn-save:hover {
            background: var(--ei-primary-hover);
        }

        .invalid-feedback {
            color: #d60000;
            font-size: 13px;
            margin-top: -8px;
            margin-bottom: 8px;
            text-align: left;
        }

        .product-item {
            background: #f8fafc;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 15px;
            position: relative;
        }

        .product-item-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }

        .product-item-title {
            font-weight: bold;
            color: #333;
            font-size: 14px;
        }

        .btn-remove-product {
            background: #dc3545;
            color: white;
            border: none;
            padding: 5px 12px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
        }

        .btn-remove-product:hover {
            background: #c82333;
        }

        .product-fields {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        .product-fields>div {
            grid-column: span 1;
        }

        .product-fields>div.full-width {
            grid-column: span 2;
        }

        .btn-add-product {
            background: #28a745;
            color: white;
            border: none;
            padding: 10px 18px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
            font-size: 14px;
            margin-bottom: 15px;
            width: 100%;
        }

        .btn-add-product:hover {
            background: #218838;
        }

        .stock-info {
            font-size: 12px;
            color: #666;
            margin-top: -8px;
            margin-bottom: 8px;
        }
    </style>
    <div class="form-bg">
        <div class="form-container">
            <h2>Nueva transferencia</h2>
            <form method="POST" action="{{ route('transfer-orders.store') }}" autocomplete="off" id="transferForm">
                @csrf
                @if(session('error'))
                    <div class="alert alert-danger"
                        style="margin-bottom:15px; text-align:center; padding:12px; background:#ffebee; color:#c62828; border-radius:6px;">
                        {{ session('error') }}
                    </div>
                @endif

                <label for="warehouse_from_id">Bodega origen*</label>
                <select name="warehouse_from_id" id="warehouse_from_id" required onchange="loadProductsForWarehouse()">
                    <option value="">Seleccione</option>
                    @foreach($warehousesFrom as $wh)
                        <option value="{{ $wh->id }}" {{ old('warehouse_from_id') == $wh->id ? 'selected' : '' }}>
                            {{ $wh->nombre }}{{ $wh->ciudad ? ' - ' . $wh->ciudad : '' }}
                        </option>
                    @endforeach
                </select>
                @error('warehouse_from_id') <div class="invalid-feedback">{{ $message }}</div>@enderror

                <label for="warehouse_to_id">Bodega destino*</label>
                <select name="warehouse_to_id" id="warehouse_to_id" required>
                    <option value="">Seleccione</option>
                    @foreach($warehousesTo as $wh)
                        <option value="{{ $wh->id }}" {{ old('warehouse_to_id') == $wh->id ? 'selected' : '' }}>
                            {{ $wh->nombre }}{{ $wh->ciudad ? ' - ' . $wh->ciudad : '' }}
                        </option>
                    @endforeach
                </select>
                @error('warehouse_to_id') <div class="invalid-feedback">{{ $message }}</div>@enderror

                <div id="pablo-rojas-info"
                    style="display:none; background:#e3f2fd; padding:10px; border-radius:6px; margin-bottom:15px; font-size:13px; color:#1565c0;">
                    ℹ️ Desde Pablo Rojas solo se pueden despachar productos medidos en Cajas
                </div>

                <div style="margin-top: 20px; margin-bottom: 10px;">
                    <label style="margin-bottom: 10px;">Productos a transferir*</label>
                    <button type="button" class="btn-add-product" onclick="addProduct()">+ Agregar Producto</button>
                </div>

                <div id="products-container">
                    <!-- Los productos se agregarán aquí dinámicamente -->
                </div>

                @error('products') <div class="invalid-feedback">{{ $message }}</div>@enderror

                <div style="margin-bottom: 14px;">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-weight: normal;">
                        <input type="checkbox" name="use_external_driver" id="use_external_driver" value="1" {{ old('use_external_driver') ? 'checked' : '' }} style="width: auto; margin: 0;">
                        <span>Conductor externo (no registrado)</span>
                    </label>
                </div>

                <div id="driver-registered-block">
                    <label for="driver_id">Placa del Vehículo*</label>
                    <select name="driver_id" id="driver_id" onchange="setConductorFromPlate(this)">
                        <option value="">Seleccione</option>
                        @foreach($drivers as $driver)
                            <option value="{{ $driver->id }}" data-name="{{ $driver->name }}" data-id="{{ $driver->identity }}" {{ old('driver_id') == $driver->id ? 'selected' : '' }}>
                                {{ $driver->vehicle_plate }} - {{ $driver->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('driver_id') <div class="invalid-feedback">{{ $message }}</div>@enderror
                    <label for="conductor_show">Conductor</label>
                    <input type="text" id="conductor_show" value="{{ old('conductor_show') }}" readonly style="background:#e9ecef; pointer-events:none;">
                </div>

                <div id="driver-external-block" style="display: none;">
                    <label for="external_driver_name">Nombre del conductor*</label>
                    <input type="text" name="external_driver_name" id="external_driver_name" value="{{ old('external_driver_name') }}" maxlength="255" placeholder="Nombre completo">
                    @error('external_driver_name') <div class="invalid-feedback">{{ $message }}</div>@enderror
                    <label for="external_driver_identity">Cédula / NIT*</label>
                    <input type="text" name="external_driver_identity" id="external_driver_identity" value="{{ old('external_driver_identity') }}" maxlength="50" placeholder="Documento de identidad">
                    @error('external_driver_identity') <div class="invalid-feedback">{{ $message }}</div>@enderror
                    <label for="external_driver_plate">Placa del vehículo*</label>
                    <input type="text" name="external_driver_plate" id="external_driver_plate" value="{{ old('external_driver_plate') }}" maxlength="50" placeholder="Placa">
                    @error('external_driver_plate') <div class="invalid-feedback">{{ $message }}</div>@enderror
                    <label for="external_driver_phone">Teléfono del conductor</label>
                    <input type="text" name="external_driver_phone" id="external_driver_phone" value="{{ old('external_driver_phone') }}" maxlength="20" placeholder="Número de teléfono">
                    @error('external_driver_phone') <div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <label for="note">Notas</label>
                <textarea name="note" id="note" rows="2" placeholder="Opcional">{{ old('note') }}</textarea>
                @error('note') <div class="invalid-feedback">{{ $message }}</div>@enderror

                <div style="margin-top: 15px; margin-bottom: 15px;">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-weight: normal;">
                        <input type="checkbox" name="show_signatures" id="show_signatures" value="1" {{ old('show_signatures') ? 'checked' : '' }} style="width: auto; margin: 0;">
                        <span>Mostrar campos de firma (Nombre y NIT/Cédula) en el PDF</span>
                    </label>
                </div>

                <div id="weight-box"
                    style="margin-top: 10px; background: #e8f5e9; padding: 10px; border-radius: 8px; border: 1px solid #c8e6c9;">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span id="weight-title" style="font-weight: bold; color: #2e7d32;">Peso total de la
                            transferencia:</span>
                        <span id="total-transfer-weight" style="font-weight: bold; color: #1b5e20; font-size: 16px;">0.00
                            kg</span>
                    </div>
                    <div id="capacity-alert"
                        style="display: none; margin-top: 5px; color: #d32f2f; font-weight: bold; font-size: 13px;">
                        ⚠️ El peso total excede la capacidad de carga del conductor (<span
                            id="driver-capacity-val">0.00</span> kg).
                    </div>
                </div>

                <div class="actions">
                    <a href="{{ route('transfer-orders.index') }}" class="btn-cancel">Cancelar</a>
                    <button type="submit" class="btn-save" id="btn-save">Guardar</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        let productIndex = 0;
        let availableProducts = [];
        const driverCapacities = @json($drivers->pluck('capacity', 'id'));

        function toggleDriverBlocks() {
            const useExternal = document.getElementById('use_external_driver').checked;
            const blockReg = document.getElementById('driver-registered-block');
            const blockExt = document.getElementById('driver-external-block');
            const driverSelect = document.getElementById('driver_id');
            const extName = document.getElementById('external_driver_name');
            const extId = document.getElementById('external_driver_identity');
            const extPlate = document.getElementById('external_driver_plate');
            const extPhone = document.getElementById('external_driver_phone');
            if (useExternal) {
                if (blockReg) blockReg.style.display = 'none';
                if (blockExt) blockExt.style.display = 'block';
                if (driverSelect) { driverSelect.removeAttribute('required'); driverSelect.value = ''; }
                if (extName) extName.setAttribute('required', 'required');
                if (extId) extId.setAttribute('required', 'required');
                if (extPlate) extPlate.setAttribute('required', 'required');
                document.getElementById('conductor_show').value = '';
            } else {
                if (blockReg) blockReg.style.display = 'block';
                if (blockExt) blockExt.style.display = 'none';
                if (driverSelect) driverSelect.setAttribute('required', 'required');
                if (extName) { extName.removeAttribute('required'); extName.value = ''; }
                if (extId) { extId.removeAttribute('required'); extId.value = ''; }
                if (extPlate) { extPlate.removeAttribute('required'); extPlate.value = ''; }
                if (extPhone) { extPhone.value = ''; }
            }
            calculateTotalWeightAndCheckCapacity();
        }

        function setConductorFromPlate(sel) {
            let n = sel.options[sel.selectedIndex].getAttribute('data-name');
            let cid = sel.options[sel.selectedIndex].getAttribute('data-id');
            document.getElementById('conductor_show').value = (n && cid) ? (n + ' (' + cid + ')') : '';
            calculateTotalWeightAndCheckCapacity();
        }

        function calculateTotalWeightAndCheckCapacity() {
            let totalWeight = 0;
            const productItems = document.querySelectorAll('.product-item');

            productItems.forEach((item, idx) => {
                const productSelect = document.getElementById(`product-select-${idx}`);
                const quantityInput = document.getElementById(`quantity-${idx}`);
                const containerSelect = document.getElementById(`container-select-${idx}`);
                const manualWeightInput = document.getElementById(`weight-per-box-${idx}`);

                if (productSelect && productSelect.value !== "" && quantityInput) {
                    const product = availableProducts[productSelect.value];
                    const quantity = parseInt(quantityInput.value) || 0;
                    
                    let weightPerBox = 0;
                    
                    // Prioridad 1: Peso manual ingresado por el usuario
                    if (manualWeightInput && manualWeightInput.value) {
                        weightPerBox = parseFloat(manualWeightInput.value) || 0;
                    }
                    // Prioridad 2: Peso del contenedor seleccionado
                    else if (containerSelect && containerSelect.value) {
                        const selectedOption = containerSelect.selectedOptions[0];
                        if (selectedOption) {
                            const containerWeight = selectedOption.getAttribute('data-weight');
                            if (containerWeight && containerWeight !== '') {
                                weightPerBox = parseFloat(containerWeight) || 0;
                            }
                        }
                    }
                    // Prioridad 3: Peso del producto (fallback)
                    else {
                        weightPerBox = parseFloat(product.weight_per_box) || 0;
                    }
                    
                    totalWeight += (quantity * weightPerBox);
                }
            });

            document.getElementById('total-transfer-weight').textContent = totalWeight.toFixed(2) + ' kg';

            const driverSelect = document.getElementById('driver_id');
            const alertDiv = document.getElementById('capacity-alert');
            const saveBtn = document.getElementById('btn-save');
            const capacitySpan = document.getElementById('driver-capacity-val');
            const weightBox = document.getElementById('weight-box');
            const weightTitle = document.getElementById('weight-title');
            const weightVal = document.getElementById('total-transfer-weight');

            const useExternalDriver = document.getElementById('use_external_driver') && document.getElementById('use_external_driver').checked;
            if (useExternalDriver) {
                alertDiv.style.display = 'none';
                saveBtn.disabled = false;
                saveBtn.style.opacity = '1';
                saveBtn.style.cursor = 'pointer';
                weightBox.style.background = '#e8f5e9';
                weightBox.style.borderColor = '#c8e6c9';
                weightTitle.style.color = '#2e7d32';
                weightVal.style.color = '#1b5e20';
            } else if (driverSelect && driverSelect.value !== "") {
                const driverId = driverSelect.value;
                const capacity = parseFloat(driverCapacities[driverId]) || 0;

                capacitySpan.textContent = capacity.toFixed(2);

                if (capacity > 0 && totalWeight > capacity) {
                    alertDiv.style.display = 'block';
                    saveBtn.disabled = true;
                    saveBtn.style.opacity = '0.5';
                    saveBtn.style.cursor = 'not-allowed';

                    // Style as RED/WARNING
                    weightBox.style.background = '#ffebee';
                    weightBox.style.borderColor = '#ffcdd2';
                    weightTitle.style.color = '#c62828';
                    weightVal.style.color = '#b71c1c';
                } else {
                    alertDiv.style.display = 'none';
                    saveBtn.disabled = false;
                    saveBtn.style.opacity = '1';
                    saveBtn.style.cursor = 'pointer';

                    // Style as GREEN/OK
                    weightBox.style.background = '#e8f5e9';
                    weightBox.style.borderColor = '#c8e6c9';
                    weightTitle.style.color = '#2e7d32';
                    weightVal.style.color = '#1b5e20';
                }
            } else {
                alertDiv.style.display = 'none';
                saveBtn.disabled = false;
                saveBtn.style.opacity = '1';
                saveBtn.style.cursor = 'pointer';
                weightBox.style.background = '#e8f5e9';
                weightBox.style.borderColor = '#c8e6c9';
                weightTitle.style.color = '#2e7d32';
                weightVal.style.color = '#1b5e20';
            }
        }

        async function loadProductsForWarehouse() {
            const warehouseFrom = document.getElementById('warehouse_from_id');
            const infoDiv = document.getElementById('pablo-rojas-info');

            if (!warehouseFrom || !warehouseFrom.value) {
                availableProducts = [];
                updateProductSelects();
                if (infoDiv) infoDiv.style.display = 'none';
                return;
            }

            const warehouseId = parseInt(warehouseFrom.value);

            // Mostrar mensaje de bodegas que reciben contenedores
            if (infoDiv) {
                infoDiv.style.display = 'block';
                infoDiv.textContent = 'ℹ️ Desde esta bodega solo se pueden despachar productos medidos en Cajas';
            }

            try {
                const response = await fetch(`{{ route('transfer-orders.get-products', ':id') }}`.replace(':id', warehouseId));
                if (!response.ok) throw new Error('Error al cargar productos');

                availableProducts = await response.json();
                updateProductSelects();

                // Limpiar selecciones de productos y contenedores cuando cambie la bodega
                const productSelects = document.querySelectorAll('select[id^="product-select-"]');
                productSelects.forEach(select => {
                    select.value = '';
                    const index = select.id.replace('product-select-', '');
                    const containerSelect = document.getElementById(`container-select-${index}`);
                    if (containerSelect) {
                        containerSelect.innerHTML = '<option value="">Primero seleccione un producto</option>';
                    }
                    const stockInfo = document.getElementById(`stock-info-${index}`);
                    if (stockInfo) stockInfo.innerHTML = '';
                });
            } catch (error) {
                console.error('Error:', error);
                availableProducts = [];
                updateProductSelects();
            }
        }

        function updateProductSelects() {
            const productSelects = document.querySelectorAll('select[id^="product-select-"]');
            productSelects.forEach(select => {
                const selectedValue = select.value; // This is now the INDEX

                // Limpiar opciones
                select.innerHTML = '<option value="">Seleccione un producto</option>';

                // Agregar productos disponibles
                availableProducts.forEach((product, index) => {
                    const option = document.createElement('option');
                    let displayText = `${product.nombre}`;
                    if (product.medidas) {
                        displayText += ` - ${product.medidas}`;
                    }
                    displayText += ` (${product.codigo})`;

                    // Mostrar láminas por caja si existe
                    if (product.sheets_per_box) {
                        displayText += ` - ${product.sheets_per_box} láminas/caja`;
                    }

                    // Si tiene un solo contenedor, agregar la referencia
                    if (product.containers && product.containers.length === 1) {
                        displayText += ` [${product.containers[0].reference}]`;
                    }

                    option.value = index; // Use ARRAY INDEX as value to handle distinct items with same product_id
                    option.textContent = displayText;

                    // Atributos data se toman del objeto product en loadContainersForProduct, 
                    // pero los dejamos aquí por si acaso se necesitan (aunque option.value es index)
                    option.setAttribute('data-id', product.id);
                    option.setAttribute('data-tipo', product.tipo_medida || '');

                    select.appendChild(option);
                });

                // Restaurar selección si es válida (el índice sigue existiendo)
                if (selectedValue !== "" && availableProducts[selectedValue]) {
                    select.value = selectedValue;
                    // No llamamos a loadContainersForProduct aquí para evitar bucles o resets innecesarios,
                    // pero si la lista cambió drásticamente, el índice podría apuntar a otro producto.
                    // Idealmente deberíamos buscar por ID + sheets_per_box para restaurar,
                    // pero dado que cambia la bodega, se asume reset.
                }
            });
        }

        function addProduct() {
            const container = document.getElementById('products-container');
            const productItem = document.createElement('div');
            productItem.className = 'product-item';
            productItem.id = `product-${productIndex}`;

            productItem.innerHTML = `
                                <div class="product-item-header">
                                    <span class="product-item-title">Producto #${productIndex + 1}</span>
                                    <button type="button" class="btn-remove-product" onclick="removeProduct(${productIndex})">Eliminar</button>
                                </div>
                                <div class="product-fields">
                                    <div>
                                        <label>Producto*</label>
                                        <!-- Campos ocultos para enviar al servidor -->
                                        <input type="hidden" name="products[${productIndex}][product_id]" id="product-id-${productIndex}">
                                        <input type="hidden" name="products[${productIndex}][sheets_per_box]" id="sheets-per-box-${productIndex}">

                                        <!-- Select solo para UI, usa índice del array -->
                                        <select id="product-select-${productIndex}" required onchange="loadContainersForProduct(${productIndex})">
                                            <option value="">Seleccione un producto</option>
                                        </select>
                                        <div class="stock-info" id="stock-info-${productIndex}"></div>
                                    </div>
                                    <div>
                                        <label for="products[${productIndex}][container_id]">Contenedor (opcional)</label>
                                        <select name="products[${productIndex}][container_id]" id="container-select-${productIndex}">
                                            <option value="">Sin contenedor específico</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label for="products[${productIndex}][quantity]">Cantidad*</label>
                                        <input type="number" name="products[${productIndex}][quantity]" id="quantity-${productIndex}" min="1" value="1" required oninput="updateProductInfo(${productIndex})">
                                    </div>
                                    <div id="weight-input-container-${productIndex}" style="display: none;">
                                        <label for="products[${productIndex}][weight_per_box]">Peso por caja (kg)</label>
                                        <input type="number" name="products[${productIndex}][weight_per_box]" id="weight-per-box-${productIndex}" min="0" step="0.01" placeholder="Ej: 25.5" oninput="updateProductInfo(${productIndex})">
                                        <small style="color: #666; font-size: 11px; display: block; margin-top: 4px;">Este producto no tiene peso registrado. Ingrese el peso por caja.</small>
                                    </div>
                                </div>
                            `;

            container.appendChild(productItem);
            productIndex++; // Incrementa global
            updateProductSelects();
        }

        function removeProduct(index) {
            const productItem = document.getElementById(`product-${index}`);
            if (productItem) {
                productItem.remove();
                renumberProducts();
            }
        }

        function renumberProducts() {
            const items = document.querySelectorAll('.product-item');
            items.forEach((item, index) => {
                const title = item.querySelector('.product-item-title');
                if (title) {
                    title.textContent = `Producto #${index + 1}`;
                }
            });
        }

        function loadContainersForProduct(index) {
            const productSelect = document.getElementById(`product-select-${index}`);
            const containerSelect = document.getElementById(`container-select-${index}`);
            const stockInfo = document.getElementById(`stock-info-${index}`);
            const hiddenProductId = document.getElementById(`product-id-${index}`);
            const hiddenSheets = document.getElementById(`sheets-per-box-${index}`);

            if (!productSelect || !containerSelect) return;

            const selectedIndex = productSelect.value;

            if (selectedIndex !== "") {
                const product = availableProducts[selectedIndex];

                // Llenar campos ocultos
                if (hiddenProductId) hiddenProductId.value = product.id;
                if (hiddenSheets) hiddenSheets.value = product.sheets_per_box || '';

                // Cargar contenedores
                const containers = product.containers || [];
                const cajasEnContenedor = product.cajas_en_contenedor || 0;

                // El contenedor es opcional: dejarlo vacío descuenta del total del
                // producto en la bodega y la trazabilidad queda sin contenedor.
                containerSelect.innerHTML = '<option value="">Sin contenedor específico</option>';
                if (containers.length > 0) {
                    let hasWeight = false;
                    containers.forEach(container => {
                        const option = document.createElement('option');
                        option.value = container.id;
                        option.textContent = container.reference;
                        option.setAttribute('data-stock', container.stock || 0);
                        option.setAttribute('data-boxes', container.boxes || 0);
                        option.setAttribute('data-weight', container.weight_per_box || '');
                        containerSelect.appendChild(option);
                        
                        // Verificar si al menos un contenedor tiene peso
                        if (container.weight_per_box && container.weight_per_box > 0) {
                            hasWeight = true;
                        }
                    });

                    // Mostrar/ocultar campo de peso manual
                    const weightInputContainer = document.getElementById(`weight-input-container-${index}`);
                    if (weightInputContainer) {
                        if (!hasWeight) {
                            weightInputContainer.style.display = 'block';
                        } else {
                            weightInputContainer.style.display = 'none';
                        }
                    }

                    containerSelect.onchange = function () {
                        updateStockForContainer(index);
                    };

                    if (containers.length === 1) {
                        containerSelect.value = containers[0].id;
                        updateStockForContainer(index);
                    }
                } else {
                    const option = document.createElement('option');
                    option.value = '';
                    option.textContent = 'No hay contenedores disponibles';
                    option.disabled = true;
                    containerSelect.appendChild(option);
                }

                // Info inicial
                if (containerSelect.value) {
                    updateStockForContainer(index);
                } else {
                    // Mostrar info genérica si no hay contenedor seleccionado
                    const stock = product.stock || 0;
                    const tipo = product.tipo_medida;
                    const unidadesPorCaja = product.unidades_por_caja || 1;

                    if (cajasEnContenedor > 0 && containers.length === 1) {
                        const stockContenedor = cajasEnContenedor * unidadesPorCaja;
                        stockInfo.innerHTML = `Stock: ${stockContenedor} unidades (${cajasEnContenedor} cajas disponibles)`;
                    } else if (containers.length > 1) {
                        // Sin contenedor elegido se descuenta del total de la bodega,
                        // así que se informa ese total en lugar de exigir una elección.
                        const totalCajas = containers.reduce((sum, c) => sum + (parseInt(c.boxes, 10) || 0), 0);
                        stockInfo.innerHTML = `Stock total en la bodega: ${totalCajas} cajas (en ${containers.length} contenedores). Elija un contenedor sólo si quiere descontar de uno concreto.`;
                    } else if (tipo === 'caja' && unidadesPorCaja > 0) {
                        const cajasDisponibles = Math.floor(stock / unidadesPorCaja);
                        stockInfo.innerHTML = `Stock: ${stock} unidades (${cajasDisponibles} cajas disponibles)`;
                    } else {
                        stockInfo.innerHTML = `Stock: ${stock} unidades`;
                    }
                }

                updateProductInfo(index);
            } else {
                containerSelect.innerHTML = '<option value="">Primero seleccione un producto</option>';
                if (stockInfo) stockInfo.innerHTML = '';
                if (hiddenProductId) hiddenProductId.value = '';
                if (hiddenSheets) hiddenSheets.value = '';
            }
        }

        function updateStockForContainer(index) {
            const containerSelect = document.getElementById(`container-select-${index}`);
            const stockInfo = document.getElementById(`stock-info-${index}`);
            const productSelect = document.getElementById(`product-select-${index}`);

            if (!containerSelect || !stockInfo || !productSelect) return;

            const selectedContainerOption = containerSelect.selectedOptions[0];
            if (!selectedContainerOption || !selectedContainerOption.value) return;

            const selectedIndex = productSelect.value;
            if (selectedIndex === "") return;
            const product = availableProducts[selectedIndex];

            const tipo = product.tipo_medida || '';
            const unidadesPorCaja = product.unidades_por_caja || 1;

            const stockContenedor = parseFloat(selectedContainerOption.getAttribute('data-stock')) || 0;
            const boxesContenedor = parseInt(selectedContainerOption.getAttribute('data-boxes')) || 0;

            if (boxesContenedor > 0 && unidadesPorCaja > 0) {
                stockInfo.innerHTML = `Stock: ${stockContenedor} unidades (${boxesContenedor} cajas disponibles)`;
            } else if (tipo === 'caja' && unidadesPorCaja > 0) {
                const cajasDisponibles = Math.floor(stockContenedor / unidadesPorCaja);
                stockInfo.innerHTML = `Stock: ${stockContenedor} unidades (${cajasDisponibles} cajas disponibles)`;
            } else {
                stockInfo.innerHTML = `Stock: ${stockContenedor} unidades`;
            }

            updateProductInfo(index);
        }

        function updateProductInfo(index) {
            const quantityInput = document.getElementById(`quantity-${index}`);
            const stockInfo = document.getElementById(`stock-info-${index}`);

            if (!quantityInput || !stockInfo) return;

            const productSelect = document.getElementById(`product-select-${index}`);
            const containerSelect = document.getElementById(`container-select-${index}`);
            if (!productSelect || !productSelect.value) return;

            const selectedIndex = productSelect.value;
            const product = availableProducts[selectedIndex];

            const tipo = product.tipo_medida || '';
            const unidadesPorCaja = product.unidades_por_caja || 1;
            const quantity = parseInt(quantityInput.value) || 0;

            let stock = 0;
            let boxes = 0;

            if (containerSelect && containerSelect.value) {
                const containerOption = containerSelect.selectedOptions[0];
                if (containerOption) {
                    stock = parseFloat(containerOption.getAttribute('data-stock')) || 0;
                    boxes = parseInt(containerOption.getAttribute('data-boxes')) || 0;
                }
            } else {
                stock = product.stock || 0;
            }

            if (tipo === 'caja' && unidadesPorCaja > 0) {
                const cajasDisponibles = boxes > 0 ? boxes : Math.floor(stock / unidadesPorCaja);
                const unidadesRequeridas = quantity * unidadesPorCaja;
                stockInfo.innerHTML = `Stock: ${stock} unidades (${cajasDisponibles} cajas disponibles)<br>Requiere: ${unidadesRequeridas} unidades`;
            } else {
                const unidadesRequeridas = quantity;
                stockInfo.innerHTML = `Stock: ${stock} unidades<br>Requiere: ${unidadesRequeridas} unidades`;
            }

            calculateTotalWeightAndCheckCapacity();
        }

        document.addEventListener('DOMContentLoaded', function () {
            const useExternalEl = document.getElementById('use_external_driver');
            if (useExternalEl) {
                useExternalEl.addEventListener('change', toggleDriverBlocks);
                toggleDriverBlocks();
            }
            addProduct();

            document.getElementById('transferForm').addEventListener('submit', function (e) {
                const productItems = document.querySelectorAll('.product-item');
                if (productItems.length === 0) {
                    e.preventDefault();
                    alert('Debes agregar al menos un producto a la transferencia.');
                    return false;
                }
            });

            const warehouseFrom = document.getElementById('warehouse_from_id');
            if (warehouseFrom) {
                warehouseFrom.addEventListener('change', loadProductsForWarehouse);
                if (warehouseFrom.value) {
                    loadProductsForWarehouse();
                }
            }
        });
    </script>
@endsection