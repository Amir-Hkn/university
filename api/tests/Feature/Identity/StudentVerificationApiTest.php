<?php

use App\Enums\IdentityVerificationStatus as Status;
use App\IdentityVerification\Services\StudentVerificationDraftService;
use App\Models\AcademicProgram;
use App\Models\IdentityVerificationCase;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->student = User::factory()->create();

    $this->program = AcademicProgram::create([
        'code' => 'TEST-API-CE',
        'name' => 'Computer Engineering',
        'degree_level' => 'bachelor',
    ]);

    $this->endpoint = '/api/student/identity-verifications';

    $this->programEndpoint =
        '/api/student/identity-verification/programs';

    $this->service = app(
        StudentVerificationDraftService::class
    );

    $this->createDraftRequest = function (
        string $payload = '{}',
    ) {
        return $this->call(
            'POST',
            $this->endpoint,
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            $payload,
        );
    };

    $this->makeCase = function (
        User $student,
        Status $status,
    ): IdentityVerificationCase {
        $case = new IdentityVerificationCase;

        $case->user_id = $student->id;
        $case->status = $status;
        $case->requested_program_id = $this->program->id;
        $case->national_id_ciphertext = '0000000019';
        $case->birth_date = '2000-01-01';
        $case->submitted_mobile = $student->mobile;

        if ($status !== Status::Draft) {
            $case->submitted_at = now()->subHour();
        }

        if ($status->isTerminal()) {
            $case->decided_at = now();
        }

        $case->save();

        return $case->refresh();
    };
});

it('requires authentication for student verification endpoints', function () {
    $this->getJson($this->endpoint)
        ->assertUnauthorized();

    ($this->createDraftRequest)()
        ->assertUnauthorized();

    $this->getJson($this->endpoint.'/1')
        ->assertUnauthorized();

    $this->patchJson($this->endpoint.'/1', [
        'national_id' => '0000000019',
    ])->assertUnauthorized();

    $this->getJson($this->programEndpoint)
        ->assertUnauthorized();
});

it('returns JSON errors without requiring an accept header', function () {
    $this->get($this->endpoint)
        ->assertUnauthorized()
        ->assertExactJson([
            'message' => 'Unauthenticated.',
        ]);
});

it('creates an incomplete verification draft', function () {
    Sanctum::actingAs($this->student);

    $response = ($this->createDraftRequest)();

    $response->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.requested_program_id', null)
        ->assertJsonPath('data.has_national_id', false)
        ->assertJsonPath('data.has_birth_date', false)
        ->assertJsonPath('data.has_mobile', true)
        ->assertJsonPath('data.submitted_at', null)
        ->assertJsonPath('data.decided_at', null);

    $this->assertDatabaseHas('identity_verification_cases', [
        'id' => $response->json('data.id'),
        'user_id' => $this->student->id,
        'submitted_mobile' => $this->student->mobile,
        'status' => 'draft',
    ]);

    expect(
        $response->baseResponse->headers
            ->hasCacheControlDirective('no-store')
    )->toBeTrue();
});

it('supports authenticated web users through sanctum', function () {
    $this->actingAs($this->student, 'web');

    ($this->createDraftRequest)()
        ->assertCreated();

    $this->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('accepts a real sanctum bearer token', function () {
    $token = $this->student
        ->createToken('Identity API Test')
        ->plainTextToken;

    $this->withToken($token)
        ->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonPath('meta.total', 0);
});

it('rejects invalid bearer tokens', function () {
    $this->withToken('invalid-test-token')
        ->getJson($this->endpoint)
        ->assertUnauthorized();
});

it('returns conflict when a current verification case exists', function (Status $status) {
    Sanctum::actingAs($this->student);

    ($this->makeCase)($this->student, $status);

    ($this->createDraftRequest)()->assertStatus(409)->assertExactJson([
        'message' => 'The student already has a current verification case.',
    ]);

    expect($this->student->identityVerificationCases()->count())->toBe(1);
})->with([
    'draft' => [Status::Draft],
    'submitted' => [Status::Submitted],
    'approved' => [Status::Approved],
]);

it('allows a new draft after rejection without modifying history', function () {
    Sanctum::actingAs($this->student);

    $rejectedCase = ($this->makeCase)(
        $this->student,
        Status::Rejected,
    );

    $originalAttributes = $rejectedCase
        ->fresh()
        ->getRawOriginal();

    ($this->createDraftRequest)()
        ->assertCreated()
        ->assertJsonPath('data.status', 'draft');

    expect($rejectedCase->fresh()->getRawOriginal())
        ->toBe($originalAttributes);

    expect(
        $this->student->identityVerificationCases()->count()
    )->toBe(2);
});

it('updates identity details without exposing sensitive attributes', function () {
    Sanctum::actingAs($this->student);

    $case = $this->service->create($this->student);

    $response = $this->patchJson(
        $this->endpoint.'/'.$case->id,
        [
            'national_id' => '0000000019',
            'birth_date' => '2000-05-15',
            'requested_program_id' => $this->program->id,
        ],
    );

    $response->assertOk()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.has_national_id', true)
        ->assertJsonPath('data.has_birth_date', true)
        ->assertJsonPath(
            'data.requested_program_id',
            $this->program->id,
        );

    expect($response->json('data'))
        ->not->toHaveKey('national_id')
        ->not->toHaveKey('national_id_ciphertext')
        ->not->toHaveKey('birth_date')
        ->not->toHaveKey('mobile')
        ->not->toHaveKey('submitted_mobile')
        ->not->toHaveKey('storage_key')
        ->not->toHaveKey('provider_reference');

    expect($response->getContent())
        ->not->toContain('0000000019')
        ->not->toContain('2000-05-15')
        ->not->toContain($this->student->mobile);

    expect($case->fresh()->national_id_ciphertext)
        ->toBe('0000000019');

    $storedValue = DB::table('identity_verification_cases')
        ->where('id', $case->id)
        ->value('national_id_ciphertext');

    expect($storedValue)
        ->not->toBe('0000000019');
});

it('supports partial draft updates', function () {
    Sanctum::actingAs($this->student);

    $case = $this->service->create($this->student);

    $this->patchJson($this->endpoint.'/'.$case->id, [
        'national_id' => '0000000019',
    ])->assertOk()
        ->assertJsonPath('data.has_national_id', true)
        ->assertJsonPath('data.has_birth_date', false);

    $this->patchJson($this->endpoint.'/'.$case->id, [
        'birth_date' => '2000-05-15',
    ])->assertOk()
        ->assertJsonPath('data.has_national_id', true)
        ->assertJsonPath('data.has_birth_date', true);

    expect($case->fresh()->national_id_ciphertext)
        ->toBe('0000000019');
});

it('rejects invalid or unsupported update data', function (
    array $payload,
    string $errorField,
) {
    Sanctum::actingAs($this->student);

    $case = $this->service->create($this->student);

    $originalAttributes = $case
        ->fresh()
        ->getRawOriginal();

    $this->patchJson(
        $this->endpoint.'/'.$case->id,
        $payload,
    )->assertUnprocessable()
        ->assertJsonValidationErrors($errorField);

    expect($case->fresh()->getRawOriginal())
        ->toBe($originalAttributes);
})->with([
    'invalid national id checksum' => [
        ['national_id' => '0000000018'],
        'national_id',
    ],
    'numeric national id' => [
        ['national_id' => 1234567891],
        'national_id',
    ],
    'national id with whitespace' => [
        ['national_id' => ' 0000000019'],
        'national_id',
    ],
    'invalid birth date' => [
        ['birth_date' => '2000-02-30'],
        'birth_date',
    ],
    'future birth date' => [
        ['birth_date' => '9999-12-31'],
        'birth_date',
    ],
    'unknown program' => [
        ['requested_program_id' => 999999999],
        'requested_program_id',
    ],
    'invalid program' => [
        ['requested_program_id' => 0],
        'requested_program_id',
    ],
    'null national id' => [
        ['national_id' => null],
        'national_id',
    ],
    'status injection' => [
        ['status' => 'approved'],
        'data',
    ],
    'ownership injection' => [
        ['user_id' => 999999],
        'data',
    ],
    'mobile injection' => [
        ['submitted_mobile' => '+12025550199'],
        'data',
    ],
    'ciphertext injection' => [
        ['national_id_ciphertext' => 'invalid'],
        'data',
    ],
    'decision timestamp injection' => [
        ['decided_at' => '2026-01-01'],
        'data',
    ],
]);

it('rejects an empty patch object', function () {
    Sanctum::actingAs($this->student);

    $case = $this->service->create($this->student);

    $this->call(
        'PATCH',
        $this->endpoint.'/'.$case->id,
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'application/json'],
        '{}',
    )->assertUnprocessable()
        ->assertJsonValidationErrors('data');
});

it('rejects unsupported fields during draft creation', function () {
    Sanctum::actingAs($this->student);

    $this->postJson($this->endpoint, [
        'user_id' => 999999,
        'status' => 'approved',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('data');

    $this->assertDatabaseCount(
        'identity_verification_cases',
        0,
    );
});

it('rejects invalid JSON and non-object payloads', function (string $payload) {
    Sanctum::actingAs($this->student);

    ($this->createDraftRequest)($payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('data');

    $this->assertDatabaseCount(
        'identity_verification_cases',
        0,
    );
})->with([
    'malformed json' => ['{invalid'],
    'array' => ['[]'],
    'null' => ['null'],
    'string' => ['"invalid"'],
]);

it('rejects non-json draft creation requests', function () {
    Sanctum::actingAs($this->student);

    $this->post($this->endpoint)
        ->assertStatus(415);
});

it('rejects identity fields supplied through query parameters', function () {
    Sanctum::actingAs($this->student);

    $case = $this->service->create($this->student);

    $this->patchJson(
        $this->endpoint.'/'.$case->id.'?national_id=0000000019',
        ['birth_date' => '2000-05-15'],
    )->assertUnprocessable()
        ->assertJsonValidationErrors('data');

    expect($case->fresh()->birth_date)
        ->toBeNull();
});

it('returns only verification history owned by the student', function () {
    Sanctum::actingAs($this->student);

    $rejected = ($this->makeCase)(
        $this->student,
        Status::Rejected,
    );

    $draft = $this->service->create($this->student);

    $otherStudent = User::factory()->create();

    $this->service->create($otherStudent);

    $this->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.id', $draft->id)
        ->assertJsonPath('data.1.id', $rejected->id);
});

it('paginates verification history', function () {
    Sanctum::actingAs($this->student);

    for ($index = 0; $index < 16; $index++) {
        ($this->makeCase)(
            $this->student,
            Status::Rejected,
        );
    }

    $this->getJson($this->endpoint.'?page=1')
        ->assertOk()
        ->assertJsonCount(15, 'data')
        ->assertJsonPath('meta.total', 16)
        ->assertJsonPath('meta.current_page', 1);

    $this->getJson($this->endpoint.'?page=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.current_page', 2);
});

it('rejects invalid pagination values', function (string $page) {
    Sanctum::actingAs($this->student);

    $this->getJson($this->endpoint.'?page='.$page)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('page');
})->with([
    '0',
    '-1',
    'invalid',
    '10001',
]);

it('allows students to retrieve their own case', function () {
    Sanctum::actingAs($this->student);

    $case = $this->service->create($this->student);

    $this->getJson($this->endpoint.'/'.$case->id)
        ->assertOk()
        ->assertJsonPath('data.id', $case->id);
});

it('returns identical not found responses for missing and foreign cases', function () {
    Sanctum::actingAs($this->student);

    $otherStudent = User::factory()->create();

    $otherCase = $this->service->create($otherStudent);

    $foreignResponse = $this->getJson(
        $this->endpoint.'/'.$otherCase->id
    )->assertNotFound();

    $missingResponse = $this->getJson(
        $this->endpoint.'/999999999'
    )->assertNotFound();

    expect($foreignResponse->json())
        ->toBe($missingResponse->json());
});

it('prevents students from modifying another students case', function () {
    Sanctum::actingAs($this->student);

    $otherStudent = User::factory()->create();

    $case = $this->service->create($otherStudent);

    $originalAttributes = $case
        ->fresh()
        ->getRawOriginal();

    $this->patchJson(
        $this->endpoint.'/'.$case->id,
        ['national_id' => '0000000019'],
    )->assertNotFound();

    expect($case->fresh()->getRawOriginal())
        ->toBe($originalAttributes);
});

it('rejects unsupported case identifiers', function (
    string $caseId,
) {
    Sanctum::actingAs($this->student);

    $this->getJson($this->endpoint.'/'.$caseId)
        ->assertNotFound();
})->with([
    '0',
    '-1',
    'invalid',
    '999999999999999999999999999999',
]);

it('prevents modification of non-draft cases', function (
    Status $status,
) {
    Sanctum::actingAs($this->student);

    $case = ($this->makeCase)(
        $this->student,
        $status,
    );

    $originalAttributes = $case
        ->fresh()
        ->getRawOriginal();

    $this->patchJson(
        $this->endpoint.'/'.$case->id,
        ['birth_date' => '2001-01-01'],
    )->assertStatus(409)
        ->assertExactJson([
            'message' =>
                'Only draft verification cases can be modified.',
        ]);

    expect($case->fresh()->getRawOriginal())
        ->toBe($originalAttributes);
})->with([
    'submitted' => [Status::Submitted],
    'approved' => [Status::Approved],
    'rejected' => [Status::Rejected],
]);

it('denies access to non-student roles', function (
    string $roleCode,
) {
    $role = Role::query()->firstOrCreate(
        ['code' => $roleCode],
        ['name' => $roleCode],
    );

    $actor = User::factory()->forRole($role)->create();

    $case = $this->service->create($this->student);

    Sanctum::actingAs($actor);

    $this->getJson($this->endpoint)
        ->assertForbidden();

    ($this->createDraftRequest)()
        ->assertForbidden();

    $this->getJson($this->endpoint.'/'.$case->id)
        ->assertForbidden();

    $this->patchJson($this->endpoint.'/'.$case->id, [
        'birth_date' => '2000-01-01',
    ])->assertForbidden();

    $this->getJson($this->programEndpoint)
        ->assertForbidden();
})->with([
    'teacher',
    'education',
    'store_management',
    'site_admin',
    'support',
]);

it('denies access to suspended students', function () {
    $student = User::factory()
        ->suspended()
        ->create();

    Sanctum::actingAs($student);

    $this->getJson($this->endpoint)
        ->assertForbidden();

    ($this->createDraftRequest)()
        ->assertForbidden();

    $this->getJson($this->programEndpoint)
        ->assertForbidden();
});

it('requires a verified mobile for draft mutations', function () {
    $case = $this->service->create($this->student);

    User::query()
        ->whereKey($this->student->id)
        ->update(['mobile_verified_at' => null]);

    Sanctum::actingAs($this->student->fresh());

    $this->getJson($this->endpoint.'/'.$case->id)
        ->assertOk();

    ($this->createDraftRequest)()
        ->assertForbidden();

    $this->patchJson($this->endpoint.'/'.$case->id, [
        'birth_date' => '2000-01-01',
    ])->assertForbidden();
});

it('returns the academic program reference catalog', function () {
    Sanctum::actingAs($this->student);

    $response = $this->getJson(
        $this->programEndpoint
    );

    $response->assertOk()
        ->assertJsonPath('meta.per_page', 50)
        ->assertJsonFragment([
            'id' => $this->program->id,
            'code' => 'TEST-API-CE',
            'name' => 'Computer Engineering',
            'degree_level' => 'bachelor',
        ]);

    expect(
        $response->json('data.0')
    )->not->toHaveKey('created_at')
        ->not->toHaveKey('updated_at');
});

it('disables caching for successful and failed verification responses', function () {
    Sanctum::actingAs($this->student);

    $case = $this->service->create($this->student);

    $responses = [
        $this->getJson($this->endpoint)
            ->assertOk(),

        $this->getJson($this->endpoint.'/'.$case->id)
            ->assertOk(),

        ($this->createDraftRequest)()
            ->assertStatus(409),

        $this->getJson($this->endpoint.'/999999999')
            ->assertNotFound(),

        $this->patchJson($this->endpoint.'/'.$case->id, [
            'national_id' => 'invalid',
        ])->assertUnprocessable(),

        $this->getJson($this->programEndpoint)
            ->assertOk(),
    ];

    foreach ($responses as $response) {
        expect(
            $response->baseResponse->headers
                ->hasCacheControlDirective('no-store')
        )->toBeTrue();

        expect(
            $response->baseResponse->headers
                ->hasCacheControlDirective('private')
        )->toBeTrue();
    }
});

it('does not redirect or flash sensitive input on validation failure', function () {
    $this->actingAs($this->student, 'web');

    $case = $this->service->create($this->student);

    $this->withSession([
        'identity_test_marker' => true,
    ]);

    $response = $this->call(
        'PATCH',
        $this->endpoint.'/'.$case->id,
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'text/html',
        ],
        '{"national_id":"0000000018","birth_date":"2000-02-30"}',
    );

    $response->assertUnprocessable()
        ->assertJsonValidationErrors([
            'national_id',
            'birth_date',
        ])
        ->assertSessionMissing('_old_input.national_id')
        ->assertSessionMissing('_old_input.birth_date');

    expect($response->getContent())
        ->not->toContain('0000000018')
        ->not->toContain('2000-02-30');
});

it('redacts unexpected exceptions from responses and application reporting', function () {
    Sanctum::actingAs($this->student);

    config(['app.debug' => true]);

    Log::spy();

    Gate::before(function () {
        throw new RuntimeException(
            'Synthetic sensitive identity data',
        );
    });

    $response = $this->getJson($this->endpoint);

    $response->assertStatus(500)
        ->assertExactJson([
            'message' =>
                'An internal server error occurred.',
        ]);

    expect($response->getContent())
        ->not->toContain('Synthetic sensitive identity data')
        ->not->toContain('RuntimeException')
        ->not->toContain('trace');

    Log::shouldHaveReceived('error')
        ->with(
            'Identity verification request failed.',
            ['exception_type' => RuntimeException::class],
        )
        ->once();
});

it('applies the existing authenticated api rate limit', function () {
    Sanctum::actingAs($this->student);

    for ($index = 0; $index < 60; $index++) {
        $this->getJson($this->endpoint)
            ->assertOk();
    }

    $this->getJson($this->endpoint)
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertJsonPath(
            'message',
            'Too many requests.',
        );
});
