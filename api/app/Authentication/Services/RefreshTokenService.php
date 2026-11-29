<?php

namespace App\Authentication\Services;

use App\Enums\UserStatus;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use SensitiveParameter;
use stdClass;

final class RefreshTokenService
{
    public function __construct(
        private readonly AccessTokenService $accessTokenService,
    ) {}

    public function start(User $user, string $deviceName,): array {
        return DB::transaction(function () use ($user, $deviceName) {
            $expiresAt = now()->addDays(
                config('mobile_auth.refresh_lifetime_days'),
            );

            $familyId = DB::table('refresh_token_families')
                ->insertGetId([
                    'user_id' => $user->id,
                    'device_name' => $deviceName,
                    'expires_at' => $expiresAt,
                    'created_at' => now(),
                ]);

            return $this->issuePair(
                $user,
                $familyId,
                $deviceName,
                $expiresAt,
            );
        }, 3);
    }

    public function rotate(#[SensitiveParameter] string $refreshToken,): ?array {
        $hash = hash('sha256', $refreshToken);

        return DB::transaction(function () use ($hash) {
            $familyId = DB::table('refresh_tokens')
                ->where('token_hash', $hash)
                ->value('family_id');

            if ($familyId === null) {
                return null;
            }

            $family = $this->lockFamily($familyId);

            if ($family === null || $family->revoked_at !== null) {
                return null;
            }

            // Read the token again after acquiring the family lock.
            $token = DB::table('refresh_tokens')
                ->where('family_id', $family->id)
                ->where('token_hash', $hash)
                ->first();

            if ($token === null) {
                return null;
            }

            if ($token->consumed_at !== null) {
                $this->revokeFamily($family);

                return null;
            }

            $expiresAt = Carbon::parse($family->expires_at);

            if ($expiresAt->lte(now())) {
                $this->revokeFamily($family);

                return null;
            }

            $user = User::query()->find($family->user_id);

            if (
                $user === null ||
                $user->status !== UserStatus::Active
            ) {
                $this->revokeFamily($family);

                return null;
            }

            DB::table('refresh_tokens')
                ->where('id', $token->id)
                ->update([
                    'consumed_at' => now(),
                ]);

            $user->tokens()
                ->whereKey($token->access_token_id)
                ->delete();

            return $this->issuePair(
                $user,
                $family->id,
                $family->device_name,
                $expiresAt,
            );
        }, 3);
    }

    public function revokeForAccessToken(PersonalAccessToken $accessToken,): void {
        DB::transaction(function () use ($accessToken) {
            $familyId = DB::table('refresh_tokens')
                ->where('access_token_id', $accessToken->id)
                ->value('family_id');

            if ($familyId !== null) {
                $family = $this->lockFamily($familyId);

                if ($family !== null) {
                    $this->revokeFamily($family);

                    return;
                }
            }

            // Support tokens issued before refresh tokens were introduced.
            $this->accessTokenService->revoke($accessToken);
        });
    }

    public function revokeForRefreshToken(#[SensitiveParameter] string $refreshToken,): void {
        $hash = hash('sha256', $refreshToken);

        DB::transaction(function () use ($hash) {
            $familyId = DB::table('refresh_tokens')
                ->where('token_hash', $hash)
                ->value('family_id');

            if ($familyId === null) {
                return;
            }

            $family = $this->lockFamily($familyId);

            if ($family !== null) {
                $this->revokeFamily($family);
            }
        });
    }

    private function issuePair(User $user, int $familyId, string $deviceName, CarbonInterface $expiresAt,): array {
        $refreshToken = bin2hex(random_bytes(32));

        $accessToken = $this->accessTokenService->issue(
            $user,
            $deviceName,
            $expiresAt,
        );

        DB::table('refresh_tokens')->insert([
            'family_id' => $familyId,
            'token_hash' => hash('sha256', $refreshToken),
            'access_token_id' => $accessToken->accessToken->id,
            'created_at' => now(),
        ]);

        return [
            'access_token' => $accessToken->plainTextToken,
            'refresh_token' => $refreshToken,
            'token_type' => 'Bearer',
            'expires_at' => $accessToken->accessToken
                ->expires_at
                ->toIso8601String(),
            'refresh_expires_at' => $expiresAt
                ->toIso8601String(),
        ];
    }

    private function lockFamily(int $familyId): ?stdClass
    {
        return DB::table('refresh_token_families')
            ->where('id', $familyId)
            ->lockForUpdate()
            ->first();
    }

    private function revokeFamily(stdClass $family): void
    {
        if ($family->revoked_at !== null) {
            return;
        }

        DB::table('refresh_token_families')
            ->where('id', $family->id)
            ->update([
                'revoked_at' => now(),
            ]);

        $accessTokenIds = DB::table('refresh_tokens')
            ->where('family_id', $family->id)
            ->select('access_token_id');

        $user = User::query()->find($family->user_id);

        $user?->tokens()
            ->whereIn('id', $accessTokenIds)
            ->delete();
    }

    public function pruneExpiredFamilies(): int
    {
        return DB::table('refresh_token_families')
            ->where('expires_at', '<=', now()->subDay())
            ->delete();
    }
}
