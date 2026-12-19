<?php

namespace App\Modules\Subscriptions\Exceptions;

use App\Modules\Subscriptions\Enums\ResourceKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Thrown by QuotaService::assertCanCreate when a tenant would exceed its
 * plan limit (Faz 10.2).
 *
 * Machine code is always QUOTA_EXCEEDED. The payload carries resource,
 * current_usage, limit, remaining and required_plan (current package, or
 * null for planless tenants) — never another tenant's data. Messages are
 * locale-aware (errors.quota.*); no stack traces leak (render strips
 * everything but the payload).
 */
final class QuotaExceededException extends RuntimeException
{
    public const string CODE = 'QUOTA_EXCEEDED';

    public function __construct(
        public readonly ResourceKey $resource,
        public readonly int $currentUsage,
        public readonly ?int $limit,
        public readonly ?string $requiredPlan = null,
        ?string $message = null,
    ) {
        parent::__construct($message ?? self::defaultMessage($resource, $limit));
    }

    public static function defaultMessage(ResourceKey $resource, ?int $limit): string
    {
        if ($resource === ResourceKey::StorageBytes) {
            return __('errors.quota.storage_limit');
        }

        if ($limit === null || $limit <= 0) {
            return __('errors.quota.subscription_required');
        }

        return __('errors.quota.limit_reached', [
            'limit' => $limit,
            'unit' => __('errors.quota.units.'.$resource->value),
        ]);
    }

    public function remaining(): ?int
    {
        if ($this->limit === null) {
            return null;
        }

        return max(0, $this->limit - $this->currentUsage);
    }

    public function errorCode(): string
    {
        return self::CODE;
    }

    /**
     * @return array{resource: string, current_usage: int, limit: int|null, remaining: int|null, required_plan: string|null}
     */
    public function payload(): array
    {
        return [
            'resource' => $this->resource->value,
            'current_usage' => $this->currentUsage,
            'limit' => $this->limit,
            'remaining' => $this->remaining(),
            'required_plan' => $this->requiredPlan,
        ];
    }

    /**
     * 422 JSON for API/JSON callers; redirect-back with errors for Inertia
     * form posts (same style as controller ValidationException handling).
     */
    public function render(Request $request): Response
    {
        if ($request->expectsJson()) {
            return new JsonResponse([
                'message' => $this->getMessage(),
                'code' => $this->errorCode(),
                'errors' => [$this->resource->value => [$this->getMessage()]],
                'meta' => $this->payload(),
            ], 422);
        }

        return redirect()->back()->withErrors(
            [$this->resource->value => $this->getMessage()]
        );
    }
}
