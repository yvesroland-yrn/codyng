<?php

/*
| Point d'entrée Vercel (runtime communautaire vercel-php).
| Sur Vercel, seul /tmp est inscriptible : on y place le dossier storage
| et les caches de démarrage de Laravel, puis on délègue à public/index.php.
*/

$storage = '/tmp/storage';
foreach (['app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs'] as $dir) {
    if (! is_dir("{$storage}/{$dir}")) {
        mkdir("{$storage}/{$dir}", 0755, true);
    }
}

$_ENV['LARAVEL_STORAGE_PATH'] = $_SERVER['LARAVEL_STORAGE_PATH'] = $storage;
putenv("LARAVEL_STORAGE_PATH={$storage}");

require __DIR__.'/../public/index.php';
