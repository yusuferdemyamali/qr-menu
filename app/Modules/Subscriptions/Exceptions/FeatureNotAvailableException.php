<?php

namespace App\Modules\Subscriptions\Exceptions;

use App\Modules\Subscriptions\Enums\FeatureKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Thrown when a tenant tries to use a feature its package does not grant
 * (Faz 10.2).
 *
 * Codes: FEATURE_NOT_AVAILABLE for a plan-limited feature, reused
 * SUBSCRIPTION_REQUIRED when there is no usable subscription at all, and
 * SUBSCRIPTION_EXPIRED when the subscription lapsed. The payload carries
 * feature and required_plan (current package, or null) — never another
 * tenant's data. Messages are Turkish; no stack traces leak.
 */
final class FeatureNotAvailableException extends RuntimeException
{
    public const string CODE = 'FEATURE_NOT_AVAILABLE';

    public const string REQUIRED_CODE = 'SUBSCRIPTION_REQUIRED';

    public const string EXPIRED_CODE = 'SUBSCRIPTION_EXPIRED';

    public function __construct(
        public readonly string $feature,
        public readonly ?string $requiredPlan = null,
        ?string $message = null,
        public readonly string $errorCode = self::CODE,
    ) {
        parent::__construct($message ?? "Bu özellik paketinizde kullanılamıyor ({$feature}).");
    }

    public static function forFeature(FeatureKey|string $feature, ?string $requiredPlan = null): self
    {
        $name = $feature instanceof FeatureKey ? $feature->value : $feature;

        return new self($name, $requiredPlan);
    }

    public static function subscriptionRequired(?string $feature = null): self
    {
        return new self(
            $feature ?? 'subscription',
            null,
            'Bu işlem için aktif bir abonelik gerekli.',
            self::REQUIRED_CODE
        );
    }

    public static function subscriptionExpired(?string $feature = null, ?string $requiredPlan = null): self
    {
        return new self(
            $feature ?? 'subscription',
            $requiredPlan,
            'Aboneliğinizin süresi dolmuş. Devam etmek için paketinizi yenileyin.',
            self::EXPIRED_CODE
        );
    }

    /**
     * @return array{feature: string, required_plan: string|null}
     */
    public function payload(): array
    {
        return [
            'feature' => $this->feature,
            'required_plan' => $this->requiredPlan,
        ];
    }

    /**
     * 403 JSON for API/JSON callers; redirect-back with errors for Inertia
     * form posts (same style as controller ValidationException handling).
     */
    public function render(Request $request): Response
    {
        if ($request->expectsJson()) {
            return new JsonResponse([
                'message' => $this->getMessage(),
                'code' => $this->errorCode,
                'errors' => [$this->feature => [$this->getMessage()]],
                'meta' => $this->payload(),
            ], 403);
        }

        return redirect()->back()->withErrors(
            [$this->feature => $this->getMessage()]
        );
    }
}
