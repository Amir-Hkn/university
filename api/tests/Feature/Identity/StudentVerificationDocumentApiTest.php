<?php

use App\Enums\IdentityVerificationStatus as Status;
use App\Enums\VerificationDocumentKind as Kind;
use App\IdentityVerification\Services\StudentVerificationDocumentService;
use App\IdentityVerification\Services\StudentVerificationDraftService;
use App\Models\AcademicProgram;
use App\Models\Role;
use App\Models\User;
use App\Models\VerificationDocument;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use League\Flysystem\UnableToReadFile;

uses(DatabaseMigrations::class);

beforeEach(function () {
    $this->disk = Storage::fake('identity_documents');

    $this->draftService = app(
        StudentVerificationDraftService::class,
    );

    $this->documentService = app(
        StudentVerificationDocumentService::class,
    );

    $this->student = User::factory()->create();

    $this->case = $this->draftService->create(
        $this->student,
    );

    $this->endpoint =
        '/api/student/identity-verifications/'
        .$this->case->id.'/documents';

    $this->nationalIdEndpoint =
        $this->endpoint.'/national_id_image';

    $this->makeFile = function (
        string $filename = 'synthetic-document.png',
        int $width = 80,
        int $height = 40,
    ): UploadedFile {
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
            imagepng($image, null, 0);

            $contents = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        return UploadedFile::fake()->createWithContent(
            $filename,
            $contents,
        );
    };

    $this->uploadRequest = function (
        string $endpoint,
        array $data,
    ) {
        return $this->post(
            $endpoint,
            $data,
            [
                'Content-Type' => 'multipart/form-data',
                'Accept' => 'application/json',
            ],
        );
    };
});

it('requires authentication for document endpoints', function () {
    $this->getJson($this->endpoint)
        ->assertUnauthorized();

    ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => ($this->makeFile)()],
    )->assertUnauthorized();

    $this->deleteJson($this->nationalIdEndpoint)
        ->assertUnauthorized();

    $this->getJson(
        $this->nationalIdEndpoint.'/download',
    )->assertUnauthorized();

    expect($this->disk->allFiles())->toBeEmpty();
});

it('uploads a private verification document through the api', function () {
    Sanctum::actingAs($this->student);

    $response = ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => ($this->makeFile)()],
    );

    $response->assertOk()
        ->assertJsonPath('data.kind', 'national_id_image')
        ->assertJsonPath('data.mime_type', 'image/png')
        ->assertJsonMissingPath('data.storage_key')
        ->assertJsonMissingPath('data.case_id');

    $document = VerificationDocument::findOrFail(
        $response->json('data.id'),
    );

    expect($document->case_id)->toBe($this->case->id)
        ->and($document->size_bytes)
        ->toBe($response->json('data.size_bytes'));

    $this->disk->assertExists(
        $document->storage_key,
    );

    expect($this->disk->getVisibility($document->storage_key))
        ->toBe('private');

    expect($response->getContent())
        ->not->toContain($document->storage_key);

    expect(
        $response->baseResponse->headers
            ->hasCacheControlDirective('no-store'),
    )->toBeTrue();
});

it('accepts a real sanctum bearer token for document uploads', function () {
    $token = $this->student
        ->createToken('Document API Test')
        ->plainTextToken;

    $this->withToken($token);

    ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => ($this->makeFile)()],
    )->assertOk();

    $this->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('supports the authenticated web guard for document uploads', function () {
    $this->actingAs($this->student, 'web');

    ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => ($this->makeFile)()],
    )->assertOk();

    $this->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('uses actual image content rather than the client filename', function () {
    Sanctum::actingAs($this->student);

    $response = ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        [
            'document' => ($this->makeFile)(
                'untrusted-original-filename.txt',
            ),
        ],
    );

    $response->assertOk()
        ->assertJsonPath('data.mime_type', 'image/png');

    $document = VerificationDocument::findOrFail(
        $response->json('data.id'),
    );

    expect($document->storage_key)
        ->toEndWith('.png')
        ->not->toContain('untrusted-original-filename');
});

it('replaces an existing draft document through the same endpoint', function () {
    Sanctum::actingAs($this->student);

    $first = ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => ($this->makeFile)()],
    )->assertOk();

    $documentId = $first->json('data.id');

    $oldKey = VerificationDocument::findOrFail(
        $documentId,
    )->storage_key;

    ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        [
            'document' => ($this->makeFile)(
                'replacement.png',
                160,
                80,
            ),
        ],
    )->assertOk()
        ->assertJsonPath('data.id', $documentId);

    $document = VerificationDocument::findOrFail(
        $documentId,
    );

    expect($document->storage_key)->not->toBe($oldKey);

    $this->disk->assertMissing($oldKey);
    $this->disk->assertExists($document->storage_key);

    expect($this->case->documents()->count())->toBe(1);
    expect($this->disk->allFiles())->toHaveCount(1);
});

it('lists both verification document kinds without exposing storage keys', function () {
    Sanctum::actingAs($this->student);

    foreach (Kind::cases() as $kind) {
        ($this->uploadRequest)(
            $this->endpoint.'/'.$kind->value,
            ['document' => ($this->makeFile)()],
        )->assertOk();
    }

    $response = $this->getJson($this->endpoint);

    $response->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonFragment([
            'kind' => 'national_id_image',
        ])
        ->assertJsonFragment([
            'kind' => 'latest_diploma_image',
        ]);

    foreach ($response->json('data') as $document) {
        expect($document)->not->toHaveKey('storage_key')
            ->not->toHaveKey('case_id');
    }
});

it('returns an empty document list for a new draft', function () {
    Sanctum::actingAs($this->student);

    $this->getJson($this->endpoint)
        ->assertOk()
        ->assertExactJson(['data' => []]);
});

it('returns the normalized document with secure download headers', function () {
    Sanctum::actingAs($this->student);

    $upload = ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => ($this->makeFile)()],
    )->assertOk();

    $document = VerificationDocument::findOrFail(
        $upload->json('data.id'),
    );

    $contents = $this->disk->get(
        $document->storage_key,
    );

    $response = $this->get(
        $this->nationalIdEndpoint.'/download',
    );

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader(
            'Content-Length',
            (string) $document->size_bytes,
        )
        ->assertHeader(
            'Content-Disposition',
            'attachment; filename="national_id_image.png"',
        )
        ->assertHeader(
            'X-Content-Type-Options',
            'nosniff',
        )
        ->assertHeader(
            'Referrer-Policy',
            'no-referrer',
        )
        ->assertHeader(
            'Content-Security-Policy',
            "default-src 'none'; sandbox",
        )
        ->assertContent($contents);

    $headers = $response->baseResponse->headers;

    expect($headers->hasCacheControlDirective('private'))
        ->toBeTrue()
        ->and($headers->hasCacheControlDirective('no-store'))
        ->toBeTrue();
});

it('deletes an owned draft document through the api', function () {
    Sanctum::actingAs($this->student);

    $upload = ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => ($this->makeFile)()],
    )->assertOk();

    $document = VerificationDocument::findOrFail(
        $upload->json('data.id'),
    );

    $this->deleteJson($this->nationalIdEndpoint)
        ->assertNoContent();

    expect($document->fresh())->toBeNull();

    $this->disk->assertMissing(
        $document->storage_key,
    );

    $this->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('returns not found for a missing document', function () {
    Sanctum::actingAs($this->student);

    $this->getJson(
        $this->nationalIdEndpoint.'/download',
    )->assertNotFound();

    $this->deleteJson($this->nationalIdEndpoint)
        ->assertNotFound();
});

it('rejects unsupported request content types', function () {
    Sanctum::actingAs($this->student);

    $this->postJson($this->nationalIdEndpoint, [
        'document' => 'invalid-content',
    ])->assertStatus(415);

    expect($this->disk->allFiles())->toBeEmpty();
});

it('rejects missing document uploads', function () {
    Sanctum::actingAs($this->student);

    ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        [],
    )->assertUnprocessable()
        ->assertJsonValidationErrors('document');

    expect($this->disk->allFiles())->toBeEmpty();
});

it('rejects additional multipart fields', function (
    string $field,
) {
    Sanctum::actingAs($this->student);

    ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        [
            'document' => ($this->makeFile)(),
            $field => 'untrusted-value',
        ],
    )->assertUnprocessable()
        ->assertJsonValidationErrors('data');

    expect($this->case->documents()->count())->toBe(0);
    expect($this->disk->allFiles())->toBeEmpty();
})->with([
    'user_id',
    'case_id',
    'storage_key',
    'mime_type',
    'status',
]);

it('rejects additional uploaded files', function () {
    Sanctum::actingAs($this->student);

    ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        [
            'document' => ($this->makeFile)(),
            'another_document' => ($this->makeFile)(),
        ],
    )->assertUnprocessable()
        ->assertJsonValidationErrors('data');
});

it('rejects an array of uploaded documents', function () {
    Sanctum::actingAs($this->student);

    $files = [
        'document' => [
            ($this->makeFile)(),
            ($this->makeFile)(),
        ],
    ];

    $this->call(
        'POST',
        $this->nationalIdEndpoint,
        [],
        [],
        $files,
        [
            'CONTENT_TYPE' => 'multipart/form-data',
            'HTTP_ACCEPT' => 'application/json',
        ],
    )->assertUnprocessable()->assertJsonValidationErrors('document');

    expect($this->case->documents()->count())->toBe(0);

    expect($this->disk->allFiles())->toBeEmpty();
});

it('rejects query parameters on document uploads', function () {
    Sanctum::actingAs($this->student);

    ($this->uploadRequest)(
        $this->nationalIdEndpoint.'?case_id=999999',
        ['document' => ($this->makeFile)()],
    )->assertUnprocessable()
        ->assertJsonValidationErrors('data');
});

it('rejects uploads exceeding the application file size limit', function () {
    Sanctum::actingAs($this->student);

    $file = UploadedFile::fake()->createWithContent(
        'oversized.png',
        str_repeat('a', (5 * 1024 * 1024) + 1),
    );

    ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => $file],
    )->assertUnprocessable()
        ->assertJsonValidationErrors('document');

    expect($this->case->documents()->count())->toBe(0);
    expect($this->disk->allFiles())->toBeEmpty();
});

it('rejects invalid binary content despite a trusted-looking filename', function () {
    Sanctum::actingAs($this->student);

    $file = UploadedFile::fake()->createWithContent(
        'fake-image.png',
        str_repeat('Synthetic invalid image data.', 100),
    );

    ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => $file],
    )->assertUnprocessable()
        ->assertJsonValidationErrors('document')
        ->assertJsonPath(
            'message',
            'The uploaded document is invalid.',
        );

    expect($this->case->documents()->count())->toBe(0);
    expect($this->disk->allFiles())->toBeEmpty();
});

it('prevents cross-owner document access and mutations', function () {
    $file = ($this->makeFile)();

    $contents = file_get_contents($file->getRealPath());

    $document = $this->documentService->upload(
        $this->student,
        $this->case->id,
        Kind::NationalIdImage,
        $contents,
    );

    $original = $document->fresh()->getRawOriginal();

    $otherStudent = User::factory()->create();

    Sanctum::actingAs($otherStudent);

    $this->getJson($this->endpoint)->assertNotFound();

    $this->getJson($this->nationalIdEndpoint.'/download')->assertNotFound();

    ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => ($this->makeFile)()],
    )->assertNotFound();

    $this->deleteJson($this->nationalIdEndpoint)->assertNotFound();

    expect($document->fresh()->getRawOriginal())->toBe($original);

    $this->disk->assertExists($document->storage_key);

    expect($this->disk->allFiles())->toHaveCount(1);
});

it('rejects unsupported document kinds', function () {
    Sanctum::actingAs($this->student);

    $endpoint = $this->endpoint.'/passport';

    ($this->uploadRequest)(
        $endpoint,
        ['document' => ($this->makeFile)()],
    )->assertNotFound();

    $this->getJson($endpoint.'/download')
        ->assertNotFound();

    $this->deleteJson($endpoint)
        ->assertNotFound();
});

it('rejects invalid or nonexistent verification case identifiers', function (
    string $caseId,
) {
    Sanctum::actingAs($this->student);

    $endpoint = '/api/student/identity-verifications/'
        .$caseId.'/documents';

    $this->getJson($endpoint)
        ->assertNotFound();
})->with([
    '0',
    '-1',
    '999999999',
    '999999999999999999999999999999',
    'invalid',
]);

it('denies document access to non-student accounts', function (
    string $roleCode,
) {
    $role = Role::query()->firstOrCreate(
        ['code' => $roleCode],
        ['name' => $roleCode],
    );

    $actor = User::factory()
        ->forRole($role)
        ->create();

    Sanctum::actingAs($actor);

    $this->getJson($this->endpoint)
        ->assertForbidden();

    ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => ($this->makeFile)()],
    )->assertForbidden();

    $this->getJson(
        $this->nationalIdEndpoint.'/download',
    )->assertForbidden();

    $this->deleteJson($this->nationalIdEndpoint)
        ->assertForbidden();
})->with([
    'teacher',
    'education',
    'store_management',
    'site_admin',
    'support',
]);

it('denies document access to suspended accounts', function () {
    DB::table('users')
        ->where('id', $this->student->id)
        ->update(['status' => 'suspended']);

    Sanctum::actingAs($this->student->fresh());

    $this->getJson($this->endpoint)
        ->assertForbidden();

    ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => ($this->makeFile)()],
    )->assertForbidden();
});

it('requires verified mobile for document mutations', function () {
    DB::table('users')
        ->where('id', $this->student->id)
        ->update(['mobile_verified_at' => null]);

    Sanctum::actingAs($this->student->fresh());

    $this->getJson($this->endpoint)
        ->assertOk();

    ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => ($this->makeFile)()],
    )->assertForbidden();
});

it('prevents document modifications after the draft stage', function (
    Status $status,
) {
    Sanctum::actingAs($this->student);

    $upload = ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => ($this->makeFile)()],
    )->assertOk();

    $document = VerificationDocument::findOrFail(
        $upload->json('data.id'),
    );

    $original = $document->fresh()->getRawOriginal();

    $program = AcademicProgram::create([
        'code' => 'TEST-DOC-API-CE',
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

    ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => ($this->makeFile)()],
    )->assertStatus(409);

    $this->deleteJson($this->nationalIdEndpoint)
        ->assertStatus(409);

    $this->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->get(
        $this->nationalIdEndpoint.'/download',
    )->assertOk();

    expect($document->fresh()->getRawOriginal())
        ->toBe($original);

    $this->disk->assertExists(
        $document->storage_key,
    );
})->with([
    Status::Submitted,
    Status::Approved,
    Status::Rejected,
]);

it('preserves the existing document after an invalid replacement request', function () {
    Sanctum::actingAs($this->student);

    $upload = ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => ($this->makeFile)()],
    )->assertOk();

    $document = VerificationDocument::findOrFail(
        $upload->json('data.id'),
    );

    $original = $document->fresh()->getRawOriginal();

    $file = UploadedFile::fake()->createWithContent(
        'invalid.png',
        str_repeat('Invalid image content.', 100),
    );

    ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => $file],
    )->assertUnprocessable();

    expect($document->fresh()->getRawOriginal())
        ->toBe($original);

    $this->disk->assertExists(
        $document->storage_key,
    );

    expect($this->disk->allFiles())->toHaveCount(1);
});

it('does not expose internal storage paths when a referenced file is missing', function () {
    Sanctum::actingAs($this->student);

    $upload = ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => ($this->makeFile)()],
    )->assertOk();

    $document = VerificationDocument::findOrFail(
        $upload->json('data.id'),
    );

    $this->disk->delete(
        $document->storage_key,
    );

    config(['app.debug' => true]);

    Log::spy();

    $response = $this->getJson(
        $this->nationalIdEndpoint.'/download',
    );

    $response->assertStatus(500)
        ->assertExactJson([
            'message' =>
                'An internal server error occurred.',
        ]);

    expect($response->getContent())
        ->not->toContain($document->storage_key)
        ->not->toContain('UnableToReadFile')
        ->not->toContain('trace');

    expect($document->fresh())->not->toBeNull();

    expect(
        $response->baseResponse->headers
            ->hasCacheControlDirective('no-store'),
    )->toBeTrue();

    Log::shouldHaveReceived('error')
        ->with(
            'Identity verification request failed.',
            ['exception_type' => UnableToReadFile::class],
        )
        ->once();
});

it('disables caching for document api errors', function () {
    Sanctum::actingAs($this->student);

    $responses = [
        $this->getJson(
            $this->nationalIdEndpoint.'/download',
        )->assertNotFound(),

        $this->postJson(
            $this->nationalIdEndpoint,
            [],
        )->assertStatus(415),

        ($this->uploadRequest)(
            $this->nationalIdEndpoint,
            [],
        )->assertUnprocessable(),
    ];

    foreach ($responses as $response) {
        $headers = $response->baseResponse->headers;

        expect($headers->hasCacheControlDirective('private'))
            ->toBeTrue()
            ->and($headers->hasCacheControlDirective('no-store'))
            ->toBeTrue();
    }
});

it('applies the dedicated document upload rate limit', function () {
    Sanctum::actingAs($this->student);

    for ($index = 0; $index < 6; $index++) {
        ($this->uploadRequest)(
            $this->nationalIdEndpoint,
            ['document' => ($this->makeFile)()],
        )->assertOk();
    }

    ($this->uploadRequest)(
        $this->nationalIdEndpoint,
        ['document' => ($this->makeFile)()],
    )->assertStatus(429)
        ->assertHeader('Retry-After');

    // The dedicated upload limit must not block read operations.
    $this->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonCount(1, 'data');

    expect($this->disk->allFiles())->toHaveCount(1);
});

it('rejects requests exceeding the configured post body limit', function () {
    Sanctum::actingAs($this->student);

    $this->call(
        'POST',
        $this->nationalIdEndpoint,
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'multipart/form-data',
            'CONTENT_LENGTH' => (string) ((8 * 1024 * 1024) + 1),
        ],
    )->assertStatus(413)
        ->assertJsonPath(
            'message',
            'Request payload is too large.',
        );

    expect($this->disk->allFiles())->toBeEmpty();
});
