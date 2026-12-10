<?php
declare(strict_types=1);

namespace App\Auth;

final class EffectiveAccess
{
    public readonly int $staffId;
    public readonly int $accessVersion;
    public readonly bool $isSuper;
    /** @var array<string, array<int, array{scope_kind:string, subject_id:int, class_id:int}>> */
    public readonly array $permissions;

    /** @param array<string, array<int, array{scope_kind:string, subject_id:int, class_id:int}>> $permissions */
    public function __construct(int $staffId, int $accessVersion, bool $isSuper, array $permissions = [])
    {
        $this->staffId = $staffId;
        $this->accessVersion = $accessVersion;
        $this->isSuper = $isSuper;
        $this->permissions = $permissions;
    }

    public function hasPermission(string $code): bool
    {
        return $this->isSuper || isset($this->permissions[$code]);
    }

    public function scopeFor(string $code): ScopeFilter
    {
        if ($this->isSuper) {
            return ScopeFilter::all();
        }
        if (!isset($this->permissions[$code])) {
            return ScopeFilter::none();
        }
        return ScopeFilter::fromScopes($this->permissions[$code]);
    }

    public function toArray(): array
    {
        return [
            'staff_id'   => $this->staffId,
            'v'          => $this->accessVersion,
            'expires_at' => time() + 60,
            'super'      => $this->isSuper,
            'perms'      => $this->permissions,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            (int)($data['staff_id'] ?? 0),
            (int)($data['v'] ?? 0),
            !empty($data['super']),
            is_array($data['perms'] ?? null) ? $data['perms'] : []
        );
    }
}
