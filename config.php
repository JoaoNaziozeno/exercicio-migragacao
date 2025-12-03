<?php

return (object)[
    
    'origem' => (object)[
        'host' => '127.0.0.1',
        'user' => 'root',
        'pass' => '',
        'db'   => 'sistema_proprio'
    ],
    
    'destino' => (object)[
        'host' => '127.0.0.1',
        'user' => 'root',
        'pass' => '',
        'db'   => 'sistema_proprio2'
    ],
    
    'log_file' => __DIR__ . '/migracao_full.log',
    'chunk_size' => 1000, 
    'timezone' => 'America/Araguaina',
];
?>