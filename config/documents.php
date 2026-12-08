<?php

return [
    'max_upload_kb' => 20480,
    'libreoffice' => env('LIBREOFFICE_BINARY', PHP_OS_FAMILY === 'Darwin' ? '/Applications/LibreOffice.app/Contents/MacOS/soffice' : '/usr/bin/libreoffice'),
    'pdfinfo' => env('PDFINFO_BINARY', PHP_OS_FAMILY === 'Darwin' ? '/opt/homebrew/bin/pdfinfo' : '/usr/bin/pdfinfo'),
];
