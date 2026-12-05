<?php

use App\Enums\IdentityVerificationStatus as Status;
use App\Enums\VerificationDocumentKind as Kind;
use App\Exceptions\Identity\InvalidVerificationDocument;
use App\Exceptions\Identity\VerificationDraftConflict;
use App\IdentityVerification\Services\StudentVerificationDocumentService;
use App\IdentityVerification\Services\StudentVerificationDraftService;
use App\IdentityVerification\Storage\PrivateVerificationDocumentStorage;
use App\Models\AcademicProgram;
use App\Models\Role;
use App\Models\User;
use App\Models\VerificationDocument;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToReadFile;

uses(DatabaseMigrations::class);

beforeEach(function () {
    $this->disk = Storage::fake('identity_documents');

    $this->service = app(
        StudentVerificationDocumentService::class,
    );

    $this->draftService = app(
        StudentVerificationDraftService::class,
    );

    $this->student = User::factory()->create();

    $this->case = $this->draftService->create(
        $this->student,
    );

    $this->makeImage = function (
        int $width = 320,
        int $height = 240,
    ): string {
        $image = imagecreatetruecolor(
            $width,
            $height,
        );

        $white = imagecolorallocate(
            $image,
            255,
            255,
            255,
        );

        imagefill($image, 0, 0, $white);

        ob_start();

        try {
            imagepng($image);

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    };
});

it('stores a normalized private document and its database reference', function () {
    $document = $this->service->upload(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
        ($this->makeImage)(),
    );

    expect($document->exists)->toBeTrue()
        ->and($document->case_id)->toBe($this->case->id)
        ->and($document->kind)->toBe(Kind::NationalIdImage)
        ->and($document->mime_type)->toBe('image/png');

    $this->disk->assertExists(
        $document->storage_key,
    );

    expect($this->disk->size($document->storage_key))
        ->toBe($document->size_bytes);

    expect($this->disk->getVisibility($document->storage_key))
        ->toBe('private');

    expect($document->toArray())
        ->not->toHaveKey('storage_key');

    expect(DB::transactionLevel())->toBe(0);
});

it('allows both required document kinds within a case', function () {
    foreach (Kind::cases() as $kind) {
        $this->service->upload(
            $this->student,
            $this->case->id,
            $kind,
            ($this->makeImage)(),
        );
    }

    expect($this->case->documents()->count())->toBe(2);

    expect($this->disk->allFiles())->toHaveCount(2);

    expect(
        $this->service->documents(
            $this->student,
            $this->case->id,
        )
    )->toHaveCount(2);
});

it('replaces a document without creating duplicate database records', function () {
    $first = $this->service->upload(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
        ($this->makeImage)(320, 240),
    );

    $oldKey = $first->storage_key;

    $replacement = $this->service->upload(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
        ($this->makeImage)(640, 480),
    );

    expect($replacement->id)->toBe($first->id)
        ->and($replacement->storage_key)
        ->not->toBe($oldKey);

    $this->disk->assertMissing($oldKey);

    $this->disk->assertExists(
        $replacement->storage_key,
    );

    expect($this->case->documents()->count())->toBe(1);

    expect($this->disk->allFiles())->toHaveCount(1);

    $storedImage = getimagesizefromstring(
        $this->disk->get($replacement->storage_key),
    );

    expect($storedImage[0])->toBe(640)
        ->and($storedImage[1])->toBe(480);
});

it('preserves the previous document when replacement validation fails', function () {
    $document = $this->service->upload(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
        ($this->makeImage)(),
    );

    $original = $document
        ->fresh()
        ->getRawOriginal();

    expect(
        fn () => $this->service->upload(
            $this->student,
            $this->case->id,
            Kind::NationalIdImage,
            'Invalid image data.',
        )
    )->toThrow(InvalidVerificationDocument::class);

    expect($document->fresh()->getRawOriginal())
        ->toBe($original);

    $this->disk->assertExists(
        $document->storage_key,
    );

    expect($this->disk->allFiles())->toHaveCount(1);
});

it('removes a newly written file when database persistence fails', function () {
    Event::listen(
        'eloquent.saving: '.VerificationDocument::class,
        fn () => false,
    );

    expect(
        fn () => $this->service->upload(
            $this->student,
            $this->case->id,
            Kind::NationalIdImage,
            ($this->makeImage)(),
        )
    )->toThrow(LogicException::class);

    expect($this->case->documents()->count())->toBe(0);

    expect($this->disk->allFiles())->toBeEmpty();

    expect(DB::transactionLevel())->toBe(0);
});

it('preserves the old file and removes the new file when replacement rolls back', function () {
    $document = $this->service->upload(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
        ($this->makeImage)(320, 240),
    );

    $original = $document
        ->fresh()
        ->getRawOriginal();

    $oldKey = $document->storage_key;

    Event::listen(
        'eloquent.saving: '.VerificationDocument::class,
        fn () => false,
    );

    expect(
        fn () => $this->service->upload(
            $this->student,
            $this->case->id,
            Kind::NationalIdImage,
            ($this->makeImage)(640, 480),
        )
    )->toThrow(LogicException::class);

    expect($document->fresh()->getRawOriginal())
        ->toBe($original);

    $this->disk->assertExists($oldKey);

    expect($this->disk->allFiles())
        ->toBe([$oldKey]);
});

it('does not create a database record when storage writing fails', function () {
    $failingDisk = Mockery::mock(
        FilesystemAdapter::class,
    );

    $failingDisk->shouldReceive('exists')
        ->andReturn(false);

    $failingDisk->shouldReceive('put')
        ->once()
        ->andReturn(false);

    Storage::shouldReceive('disk')
        ->with('identity_documents')
        ->andReturn($failingDisk);

    expect(
        fn () => $this->service->upload(
            $this->student,
            $this->case->id,
            Kind::NationalIdImage,
            ($this->makeImage)(),
        )
    )->toThrow(RuntimeException::class);

    expect($this->case->documents()->count())->toBe(0);

    expect(DB::transactionLevel())->toBe(0);
});

it('deletes a draft document and its stored file', function () {
    $document = $this->service->upload(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
        ($this->makeImage)(),
    );

    $this->service->delete(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
    );

    expect($document->fresh())->toBeNull();

    $this->disk->assertMissing(
        $document->storage_key,
    );
});

it('preserves the file when database deletion fails', function () {
    $document = $this->service->upload(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
        ($this->makeImage)(),
    );

    Event::listen(
        'eloquent.deleting: '.VerificationDocument::class,
        fn () => false,
    );

    expect(
        fn () => $this->service->delete(
            $this->student,
            $this->case->id,
            Kind::NationalIdImage,
        )
    )->toThrow(LogicException::class);

    expect($document->fresh())->not->toBeNull();

    $this->disk->assertExists(
        $document->storage_key,
    );
});

it('preserves committed database changes when post-commit file cleanup fails', function () {
    $document = $this->service->upload(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
        ($this->makeImage)(),
    );

    $storageKey = $document->storage_key;

    $failingDisk = Mockery::mock(
        FilesystemAdapter::class,
    );

    $failingDisk->shouldReceive('exists')
        ->with($storageKey)
        ->andReturn(true);

    $failingDisk->shouldReceive('delete')
        ->with($storageKey)
        ->once()
        ->andReturn(false);

    Storage::shouldReceive('disk')
        ->with('identity_documents')
        ->andReturn($failingDisk);

    Log::spy();

    $this->service->delete(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
    );

    expect($document->fresh())->toBeNull();

    $this->disk->assertExists($storageKey);

    Log::shouldHaveReceived('warning')
        ->with(
            'Verification document cleanup requires reconciliation.',
            ['case_id' => $this->case->id],
        )
        ->once();
});

it('allows the document owner to retrieve the stored contents', function () {
    $document = $this->service->upload(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
        ($this->makeImage)(),
    );

    $download = $this->service->download(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
    );

    expect($download->mimeType)->toBe('image/png')
        ->and($download->sizeBytes)
        ->toBe($document->size_bytes)
        ->and($download->contents())
        ->toBe($this->disk->get($document->storage_key));

    expect(
        fn () => serialize($download)
    )->toThrow(LogicException::class);
});

it('prevents cross-owner document access and mutation', function () {
    $otherStudent = User::factory()->create();

    $document = $this->service->upload(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
        ($this->makeImage)(),
    );

    expect(
        fn () => $this->service->download(
            $otherStudent,
            $this->case->id,
            Kind::NationalIdImage,
        )
    )->toThrow(ModelNotFoundException::class);

    expect(
        fn () => $this->service->documents(
            $otherStudent,
            $this->case->id,
        )
    )->toThrow(ModelNotFoundException::class);

    expect(
        fn () => $this->service->delete(
            $otherStudent,
            $this->case->id,
            Kind::NationalIdImage,
        )
    )->toThrow(ModelNotFoundException::class);

    expect(
        fn () => $this->service->upload(
            $otherStudent,
            $this->case->id,
            Kind::NationalIdImage,
            ($this->makeImage)(),
        )
    )->toThrow(ModelNotFoundException::class);

    $this->disk->assertExists(
        $document->storage_key,
    );
});

it('denies document access to non-student roles', function (
    string $roleCode,
) {
    $role = Role::query()->firstOrCreate(
        ['code' => $roleCode],
        ['name' => $roleCode],
    );

    $actor = User::factory()
        ->forRole($role)
        ->create();

    expect(
        fn () => $this->service->documents(
            $actor,
            $this->case->id,
        )
    )->toThrow(AuthorizationException::class);
})->with([
    'teacher',
    'education',
    'store_management',
    'site_admin',
    'support',
]);

it('prevents document mutations after submission or final decision', function (
    Status $status,
) {
    $document = $this->service->upload(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
        ($this->makeImage)(),
    );

    $program = AcademicProgram::create([
        'code' => 'TEST-DOCUMENT-CE',
        'name' => 'Computer Engineering',
        'degree_level' => 'bachelor',
    ]);

    $this->draftService->update(
        $this->student,
        $this->case->id,
        [
            'national_id' => '0000000019',
            'birth_date' => '2000-01-01',
            'requested_program_id' => $program->id,
        ],
    );

    DB::table('identity_verification_cases')
        ->where('id', $this->case->id)
        ->update([
            'status' => $status->value,
            'submitted_at' => now()->subHour(),
            'decided_at' => $status->isTerminal()
                ? now()
                : null,
        ]);

    expect(
        fn () => $this->service->upload(
            $this->student,
            $this->case->id,
            Kind::NationalIdImage,
            ($this->makeImage)(),
        )
    )->toThrow(VerificationDraftConflict::class);

    expect(
        fn () => $this->service->delete(
            $this->student,
            $this->case->id,
            Kind::NationalIdImage,
        )
    )->toThrow(VerificationDraftConflict::class);

    $this->disk->assertExists(
        $document->storage_key,
    );

    expect(
        $this->service->download(
            $this->student,
            $this->case->id,
            Kind::NationalIdImage,
        )->sizeBytes
    )->toBe($document->size_bytes);
})->with([
    Status::Submitted,
    Status::Approved,
    Status::Rejected,
]);

it('rejects document mutations inside an existing transaction', function () {
    DB::transaction(function () {
        expect(
            fn () => $this->service->upload(
                $this->student,
                $this->case->id,
                Kind::NationalIdImage,
                ($this->makeImage)(),
            )
        )->toThrow(LogicException::class);

        expect(
            fn () => $this->service->delete(
                $this->student,
                $this->case->id,
                Kind::NationalIdImage,
            )
        )->toThrow(LogicException::class);
    });

    expect($this->disk->allFiles())->toBeEmpty();
});

it('rejects invalid or cross-case storage keys', function (
    string $key,
) {
    $storage = app(
        PrivateVerificationDocumentStorage::class,
    );

    expect(
        fn () => $storage->assertValidKey(
            1,
            Kind::NationalIdImage,
            $key,
        )
    )->toThrow(RuntimeException::class);
})->with([
    '../public/document.jpg',
    '/etc/passwd',
    'identity-verifications/2/national_id_image/'
    .'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.jpg',
    'identity-verifications/1/latest_diploma_image/'
    .'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.jpg',
    'identity-verifications/1/national_id_image/'
    .'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.php',
]);

it('fails safely when a referenced file is missing', function () {
    $document = $this->service->upload(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
        ($this->makeImage)(),
    );

    $originalAttributes = $document
        ->fresh()
        ->getRawOriginal();

    $this->disk->delete($document->storage_key);

    $this->disk->assertMissing(
        $document->storage_key,
    );

    expect(
        fn () => $this->service->download(
            $this->student,
            $this->case->id,
            Kind::NationalIdImage,
        )
    )->toThrow(UnableToReadFile::class);

    expect($document->fresh()->getRawOriginal())
        ->toBe($originalAttributes);
});

it('denies document operations for suspended students', function () {
    $document = $this->service->upload(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
        ($this->makeImage)(),
    );

    DB::table('users')
        ->where('id', $this->student->id)
        ->update(['status' => 'suspended']);

    expect(
        fn () => $this->service->download(
            $this->student,
            $this->case->id,
            Kind::NationalIdImage,
        )
    )->toThrow(AuthorizationException::class);

    expect(
        fn () => $this->service->delete(
            $this->student,
            $this->case->id,
            Kind::NationalIdImage,
        )
    )->toThrow(AuthorizationException::class);

    $this->disk->assertExists(
        $document->storage_key,
    );
});

it('requires a verified mobile for document mutations', function () {
    $document = $this->service->upload(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
        ($this->makeImage)(),
    );

    DB::table('users')
        ->where('id', $this->student->id)
        ->update(['mobile_verified_at' => null]);

    expect(
        fn () => $this->service->upload(
            $this->student,
            $this->case->id,
            Kind::NationalIdImage,
            ($this->makeImage)(),
        )
    )->toThrow(AuthorizationException::class);

    expect(
        fn () => $this->service->delete(
            $this->student,
            $this->case->id,
            Kind::NationalIdImage,
        )
    )->toThrow(AuthorizationException::class);

    $this->disk->assertExists(
        $document->storage_key,
    );
});

it('rejects downloads when stored file size does not match metadata', function () {
    $document = $this->service->upload(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
        ($this->makeImage)(),
    );

    $this->disk->put(
        $document->storage_key,
        'Corrupted synthetic file.',
    );

    expect(
        fn () => $this->service->download(
            $this->student,
            $this->case->id,
            Kind::NationalIdImage,
        )
    )->toThrow(RuntimeException::class);

    expect($document->fresh())->not->toBeNull();
});
