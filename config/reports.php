<?php

return [
    'jasperstarter' => env('JASPERSTARTER_BINARY', base_path('vendor/geekcom/phpjasper/bin/jasperstarter/bin/jasperstarter'.(PHP_OS_FAMILY === 'Windows' ? '.exe' : ''))),
    'timeout' => (int) env('JASPER_REPORT_TIMEOUT', 120),
];
