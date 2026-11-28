<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Láminas por caja con decimales (ej. 60,12) en todo el sistema: importación,
 * contenedores de stock, transferencias, salidas y producto. Las cantidades en
 * láminas que se derivan (cajas × láminas por caja) también dejan de ser enteras.
 *
 * Se usa DOUBLE para que los valores enteros existentes sigan mostrándose como
 * "60" y no "60.00" en las vistas. ALTER directo: el proyecto no tiene doctrine/dbal.
 */
return new class extends Migration
{
    /** tabla => [columna => [nullable, default]] */
    private const COLUMNS = [
        'import_container_items' => ['sheets_per_box' => [false, '0']],
        'container_product' => ['sheets_per_box' => [false, null]],
        'transfer_order_products' => [
            'sheets_per_box' => [true, null],
            'quantity' => [false, null],
            'good_sheets' => [true, null],
            'bad_sheets' => [true, null],
        ],
        'salida_products' => ['quantity' => [false, null]],
        'products' => ['unidades_por_caja' => [true, null], 'stock' => [true, '0']],
        'archived_container_product' => ['sheets_per_box' => [false, null]],
        'archived_transfer_order_products' => [
            'sheets_per_box' => [true, null],
            'quantity' => [false, null],
            'good_sheets' => [true, null],
            'bad_sheets' => [true, null],
        ],
        'archived_salida_products' => ['quantity' => [false, null]],
    ];

    public function up()
    {
        $this->alter('DOUBLE');
    }

    public function down()
    {
        $this->alter('INT');
    }

    private function alter(string $type): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $column => [$nullable, $default]) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }
                $sql = sprintf(
                    'ALTER TABLE `%s` MODIFY `%s` %s %s%s',
                    $table,
                    $column,
                    $type === 'INT' && $table === 'import_container_items' ? 'INT UNSIGNED' : $type,
                    $nullable ? 'NULL' : 'NOT NULL',
                    $default !== null ? ' DEFAULT '.$default : ''
                );
                DB::statement($sql);
            }
        }
    }
};
