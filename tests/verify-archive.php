<?php

declare(strict_types=1);

$archive = new ZipArchive;

if ($archive->open($argv[1] ?? '') !== true) {
    throw new RuntimeException('Cannot open package archive.');
}

foreach (['composer.json', 'LICENSE', 'README.md', 'config/cascade-preview.php', 'resources/views/impact.blade.php', 'src/CascadePreviewServiceProvider.php', 'docs/FILAMENT.md'] as $required) {
    if ($archive->locateName($required) === false) {
        throw new RuntimeException('Missing distribution file: '.$required);
    }
}

for ($index = 0; $index < $archive->numFiles; $index++) {
    $name = $archive->getNameIndex($index);

    foreach (['vendor', '.git', '.github', '.agents', '.aws', '.codex', '.phpunit.cache', 'tests', '.env', 'composer.lock'] as $excluded) {
        if ($name === $excluded || str_starts_with($name, $excluded.'/')) {
            throw new RuntimeException('Unexpected distribution file: '.$name);
        }
    }
}

echo 'Package archive verified: '.$archive->numFiles." files.\n";
