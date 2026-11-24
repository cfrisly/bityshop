<?php

/*
|--------------------------------------------------------------------------
| Datos de la tienda que se muestran en el carrito
|--------------------------------------------------------------------------
| Todo se puede cambiar desde el archivo .env sin tocar el código.
*/

return [

    'envio' => [
        // Las tarifas, couriers y días de entrega se configuran en el admin:
        //   Transportistas, Zonas (departamentos) y Métodos de envío.
        // Texto de ubicación cuando el cliente no tiene dirección guardada
        'zona' => env('ENVIO_ZONA', 'Guatemala'),
    ],

    'recoger' => [
        // Lugar para recoger gratis. Si se deja vacío, la opción no aparece en el carrito
        'lugar' => env('RECOGER_LUGAR'),
        'horario' => env('RECOGER_HORARIO', 'de 9:00 a 17:00'),
        // Días hábiles para que el pedido esté listo en tienda
        'dias' => (int) env('RECOGER_DIAS', 1),
    ],


    'existencias' => [
        // Con menos de estas unidades se muestra el mensaje de urgencia en la tienda
        'pocas' => (int) env('EXISTENCIAS_POCAS', 2),
    ],

    'contra_entrega' => [
        // Formas de pago que se pagan al recibir (se buscan en el nombre, sin importar tildes ni mayúsculas).
        // No se ofrecen para comprar tarjetas de regalo: llegan por correo, no hay entrega.
        'metodos' => array_filter(array_map('trim', explode(',', env('CONTRA_ENTREGA_METODOS', 'contra entrega,contraentrega,contra reembolso')))),
    ],

    'comprobante' => [
        // Formas de pago (sin pasarela) que piden subir comprobante en Mi cuenta.
        // Se buscan estas palabras en el nombre de la forma de pago (sin importar tildes ni mayúsculas).
        'metodos' => array_filter(array_map('trim', explode(',', env('COMPROBANTE_METODOS', 'transferencia,deposito,banco,bancario,bancaria')))),
        // Tamaño máximo del archivo en KB
        'max_kb' => (int) env('COMPROBANTE_MAX_KB', 5120),
    ],

];
