<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

it('configures a dedicated private identity document disk', function () {
    $config = config('filesystems.disks.identity_documents');

    expect($config)
        ->toBeArray()
        ->and($config['driver'])->toBe('local')
        ->and($config['root'])->toBe(
            storage_path('app/identity-verification')
        )
        ->and($config['visibility'])->toBe('private')
        ->and($config['directory_visibility'])->toBe('private')
        ->and($config['serve'])->toBeFalse()
        ->and($config['throw'])->toBeTrue();
});

it('isolates identity documents from default storage disks', function () {
    $identityRoot = config(
        'filesystems.disks.identity_documents.root'
    );

    expect($identityRoot)
        ->not->toBe(config('filesystems.disks.local.root'))
        ->not->toBe(config('filesystems.disks.public.root'));
});

it('does not expose identity storage through public symbolic links', function () {
    $identityRoot = config(
        'filesystems.disks.identity_documents.root'
    );

    expect(
        array_values(config('filesystems.links'))
    )->not->toContain($identityRoot);
});

it('does not support temporary identity document urls', function () {
    $root = sys_get_temp_dir().'/identity-test-'.Str::uuid();

    try {
        $disk = Storage::build([
            ...config('filesystems.disks.identity_documents'),
            'root' => $root,
        ]);

        expect($disk->providesTemporaryUrls())->toBeFalse();

        $this->expectException(RuntimeException::class);

        $disk->temporaryUrl(
            'document.txt',
            now()->addMinutes(5),
        );
    } finally {
        File::deleteDirectory($root);
    }
});

it('stores reads and deletes files with private permissions', function () {
    $root = sys_get_temp_dir().'/identity-test-'.Str::uuid();

    try {
        $disk = Storage::build([
            ...config('filesystems.disks.identity_documents'),
            'root' => $root,
        ]);

        $path = 'cases/test-case/document.txt';

        expect(
            $disk->put($path, 'synthetic identity document')
        )->toBeTrue();

        expect($disk->exists($path))->toBeTrue();

        expect($disk->get($path))
            ->toBe('synthetic identity document');

        expect($disk->getVisibility($path))->toBe('private');

        $filePath = $disk->path($path);
        $directoryPath = dirname($filePath);

        clearstatcache();

        expect(fileperms($filePath) & 0777)->toBe(0600);
        expect(fileperms($directoryPath) & 0777)->toBe(0700);

        expect($disk->delete($path))->toBeTrue();
        expect($disk->exists($path))->toBeFalse();
    } finally {
        File::deleteDirectory($root);
    }
});
