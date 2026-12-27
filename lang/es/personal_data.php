<?php

declare(strict_types=1);

return [
    'requests' => [
        'label' => 'Solicitudes a la junta',
        'category' => 'Los documentos y la información pedidos a la junta, los detalles, cuándo y la respuesta',
        'purpose' => 'Atender el derecho de los socios a la documentación y a la información de la asociación',
        'record' => 'Solicitud a la junta',
        'fields' => [
            'document' => 'Qué se pidió',
            'purpose' => 'Más detalles',
            'asked_at' => 'Pedida el',
            'status' => 'Estado',
            'response' => 'Respuesta de la junta',
            'answered_at' => 'Respondida el',
        ],
        'no_answer' => 'Sin respuesta',
    ],
    // What whoever closes requests did: never whose request it was nor what it said
    'answered' => [
        'category' => 'Las solicitudes respondidas por quien gestiona el portal: resultado y fecha',
        'purpose' => 'Saber quién de la junta respondió cada solicitud',
        'record' => 'Solicitud respondida',
        'fields' => [
            'status' => 'Resultado',
            'answered_at' => 'Fecha',
        ],
    ],
    'proposals' => [
        'label' => 'Propuestas para el orden del día',
        'category' => 'Los puntos propuestos a la junta, el motivo, para qué asamblea, cuándo y la respuesta',
        'purpose' => 'Hacer llegar a la junta las sugerencias de los socios y responderlas',
        'record' => 'Propuesta para el orden del día',
        'fields' => [
            'point' => 'Punto propuesto',
            'reason' => 'Motivo',
            'assembly' => 'Para',
            'sent_at' => 'Enviada el',
            'status' => 'Estado',
            'response' => 'Respuesta de la junta',
            'answered_at' => 'Respondida el',
        ],
        'no_answer' => 'Sin respuesta',
        // What whoever closes proposals did: never whose proposal it was nor what it said
        'answered' => [
            'category' => 'Las propuestas respondidas por quien gestiona el portal: resultado y fecha',
            'purpose' => 'Saber quién de la junta respondió cada propuesta',
            'record' => 'Propuesta respondida',
            'fields' => [
                'status' => 'Resultado',
                'answered_at' => 'Fecha',
            ],
        ],
    ],
    'board' => [
        'label' => 'Cargos en la junta directiva',
        'category' => 'Los cargos en la junta, con el nombre publicado y sus fechas',
        'purpose' => 'Informar de quién forma la junta, a los socios o a cualquiera si la asociación la hace pública, y conservar su historial',
        'record' => 'Cargo en la junta directiva',
        'fields' => [
            'position' => 'Cargo',
            'name' => 'Nombre publicado',
            'starts_on' => 'Inicio',
            'ends_on' => 'Fin',
        ],
        'erased_name' => 'Nombre borrado',
        'erased' => [
            'name' => 'El nombre se borró al cumplirse el plazo y no se puede volver a escribir.',
            'account' => 'No se puede vincular una cuenta a un cargo con el nombre borrado.',
        ],
        'pending' => [
            'column' => 'Pendiente de borrarse',
            'column_off' => 'Se conserva sin fecha de fin',
            'on' => 'Este nombre se borrará el :date.',
            'next_sweep' => 'Este nombre se borrará en la próxima pasada diaria.',
            'no_end' => 'Este nombre está pendiente de borrarse: el plazo cuenta desde la fecha de fin, que falta.',
            'unknown' => 'Este nombre se borrará cuando se cumpla el plazo de "Conservación de exsocios".',
            'off' => 'Este nombre se conserva sin fecha de fin mientras el plazo "Conservación de exsocios" esté desactivado en la página Privacidad. Si se vuelve a activar, se borrará cuando se cumpla el plazo, contado desde la fecha de fin del cargo. Si ya se ha cumplido, en la siguiente pasada diaria.',
            'off_no_end' => 'Este nombre se conserva sin fecha de fin mientras el plazo "Conservación de exsocios" esté desactivado en la página Privacidad. Si se vuelve a activar, el plazo contará desde la fecha de fin, que falta.',
            'decides' => 'Esta fecha decide cuándo se borra el nombre. Puedes corregirla hasta entonces. Una vez borrado, el nombre no se puede recuperar.',
        ],
        'erase_now' => [
            'label' => 'Entiendo que el nombre se borrará y no se puede recuperar',
            'helper' => 'Con esta fecha de fin, el nombre se borrará en la próxima pasada diaria.',
        ],
        'somebody_elses' => [
            'label' => 'El nombre es de otra persona',
            'helper' => 'Márcalo solo si cambias el titular del cargo: el nombre nuevo no se borrará. Para corregir una errata, déjalo sin marcar.',
            'same_name' => 'Escribe el nombre de la otra persona o desmarca esta casilla.',
        ],
        // Read right after «Hasta el <fecha>, si se borrara hoy.»
        'kept' => 'La asociación conserva el historial de su junta: el nombre se mantiene :count año después de dejar el cargo.|La asociación conserva el historial de su junta: el nombre se mantiene :count años después de dejar el cargo.',
        'kept_while_held' => 'Es la fecha más temprana posible, la que tocaría si dejara hoy el cargo. La asociación conserva el historial de su junta: el nombre se mantiene mientras siga en el cargo y :count año después de dejarlo.|Es la fecha más temprana posible, la que tocaría si dejara hoy el cargo. La asociación conserva el historial de su junta: el nombre se mantiene mientras siga en el cargo y :count años después de dejarlo.',
        // With the period switched off there is no date before it
        'kept_no_end' => 'La asociación conserva el historial de su junta y ha decidido guardar sin fecha de fin el nombre de quienes tienen o han tenido un cargo. Si quieres que se borre el tuyo, pídeselo a la asociación.',
    ],
];
