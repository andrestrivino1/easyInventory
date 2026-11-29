<?php

/*
 * Datos fijos del documento de remisión (pedido de Pablo, 29-nov).
 * Las observaciones son reglamentarias: salen SIEMPRE en el PDF y no se editan
 * desde la remisión (la remisión solo puede agregar una nota adicional).
 */
return [
    'company' => [
        'name' => 'VIDRIOS JYP SAS',
        'nit' => '901.701.161-4',
        'address' => 'AV CRA 7 127-48 OF 407',
        'phone' => '(57) 3173049853',
        'city' => 'Bogotá - Colombia',
        'email' => 'gerencia@vidriosjyp.com.co',
    ],

    'observations' => [
        'Responsables de IVA',
        'No somos Grandes Contribuyentes-No somos Autorretenedores Actividad Económica 4663-Tarifa 7 por mil',
        'Favor abstenerse a realizar retención en ICA fuera de la ciudad de Buenaventura',
        'FAVOR CONSIGNAR EN LA CUENTA DE AHORROS No.84300003298 DE BANCOLOMBIA',
    ],
];
