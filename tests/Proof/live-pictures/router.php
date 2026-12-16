<?php
$public=realpath(__DIR__.'/../../../public');
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$file=realpath($public.$path);
if($path!=='/'&&$file&&str_starts_with($file,$public.DIRECTORY_SEPARATOR)&&is_file($file))return false;
require __DIR__.'/../../../vendor/autoload.php';
$app=require __DIR__.'/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$app->make(Illuminate\Foundation\Vite::class)->useHotFile(sys_get_temp_dir().'/cuepath-proof-no-hot');
$app->handleRequest(Illuminate\Http\Request::capture());
