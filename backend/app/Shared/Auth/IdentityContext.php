<?php

declare(strict_types=1);

namespace App\Shared\Auth;

use Illuminate\Http\Request;

final readonly class IdentityContext
{
    public function __construct(public string $userId, public Role $role, public ?string $schoolId, public ?string $membershipId) {}

    public static function from(Request $request): self
    {
        $context = $request->attributes->get(self::class);
        abort_unless($context instanceof self, 401);

        return $context;
    }

    public function school(): string
    {
        abort_if($this->schoolId === null, 403);

        return $this->schoolId;
    }

    public function allow(Role ...$roles): void
    {
        abort_unless(in_array($this->role, $roles, true), 403);
    }
}
