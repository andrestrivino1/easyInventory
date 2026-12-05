<div class="card mb-3">
    <div class="card-header bg-light"><strong>Gastos del viaje</strong></div>
    <div class="card-body p-0">
        <div class="p-2 border-bottom bg-light-subtle">
            <div class="row g-2 align-items-center">
                <label class="col-auto col-form-label col-form-label-sm fw-bold mb-0">Descuentos (empresa)</label>
                <div class="col-auto">
                    <input type="number" name="descuentos" class="form-control form-control-sm text-end" min="0"
                           x-model.number="descuentos" x-on:input="recalc()"
                           value="{{ old('descuentos', $liq->descuentos ?? 0) }}" style="max-width:160px">
                </div>
                <div class="col-auto small text-muted">Suma a la sumatoria de gastos del viaje.</div>
            </div>
        </div>
        <table class="table table-sm table-bordered m-0">
            <thead class="table-light">
                <tr>
                    <th>DESCRIPCIÓN</th>
                    <th class="text-end" style="width:35%">VALOR</th>
                    <th class="text-end" style="width:20%">GALONES</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="(exp, idx) in expenses" :key="exp.expense_category_id">
                    <tr>
                        <td>
                            <span x-text="exp.category_name"></span>
                            <input type="hidden" :name="'expenses[' + idx + '][expense_category_id]'" :value="exp.expense_category_id">
                            <template x-if="exp.can_credit">
                                <label class="ms-2 small fw-normal text-muted" style="cursor:pointer;" title="Lo paga la empresa a crédito: no se descuenta del anticipo del conductor (sí cuenta en la ganancia).">
                                    <input type="checkbox" class="form-check-input" style="margin:0 2px 0 0; vertical-align:-2px;"
                                           :name="'expenses[' + idx + '][a_credito]'" value="1"
                                           x-model="exp.a_credito">
                                    A crédito
                                </label>
                            </template>
                        </td>
                        <td>
                            <input type="number" min="0" class="form-control form-control-sm text-end"
                                   :name="'expenses[' + idx + '][valor]'"
                                   x-model.number="exp.valor"
                                   x-on:input="recalc()">
                        </td>
                        <td>
                            <template x-if="exp.has_galones">
                                <input type="number" step="0.01" min="0"
                                       class="form-control form-control-sm text-end"
                                       :name="'expenses[' + idx + '][galones]'"
                                       x-model.number="exp.galones">
                            </template>
                            <template x-if="!exp.has_galones">
                                <span class="text-muted">—</span>
                            </template>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</div>
