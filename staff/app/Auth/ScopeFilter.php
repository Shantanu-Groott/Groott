<?php
declare(strict_types=1);

namespace App\Auth;

use InvalidArgumentException;

/**
 * Parameterized scope filter representing ALL, empty (0=1), or specific subject/class tuples.
 */
final class ScopeFilter
{
    private bool $isAll;
    /** @var array<int, array{scope_kind:string, subject_id:int, class_id:int}> */
    private array $scopes;

    /** @param array<int, array{scope_kind:string, subject_id:int, class_id:int}> $scopes */
    private function __construct(bool $isAll, array $scopes = [])
    {
        $this->isAll = $isAll;
        $this->scopes = $scopes;
    }

    public static function all(): self
    {
        return new self(true);
    }

    public static function none(): self
    {
        return new self(false, []);
    }

    /** @param array<int, array{scope_kind:string, subject_id:int, class_id:int}> $scopes */
    public static function fromScopes(array $scopes): self
    {
        foreach ($scopes as $s) {
            if (($s['scope_kind'] ?? '') === 'all') {
                return self::all();
            }
        }
        return new self(false, $scopes);
    }

    public function isAll(): bool
    {
        return $this->isAll;
    }

    public function isEmpty(): bool
    {
        return !$this->isAll && $this->scopes === [];
    }

    /** @return array<int, array{scope_kind:string, subject_id:int, class_id:int}> */
    public function scopes(): array
    {
        return $this->scopes;
    }

    /**
     * Checks object-level authorization context against this ScopeFilter.
     * Throws InvalidArgumentException if a required dimension is absent in $context.
     */
    public function matches(array $context, string $scopeDim): bool
    {
        if ($this->isAll) {
            return true;
        }
        if ($this->scopes === []) {
            return false;
        }

        $subjectId = isset($context['subject_id']) ? (int)$context['subject_id'] : null;
        $classId = isset($context['class_id']) ? (int)$context['class_id'] : null;

        if ($scopeDim === 'subject' && ($subjectId === null || $subjectId <= 0)) {
            throw new InvalidArgumentException('Missing required subject_id in authorization context.');
        }
        if ($scopeDim === 'class' && ($classId === null || $classId <= 0)) {
            throw new InvalidArgumentException('Missing required class_id in authorization context.');
        }
        if ($scopeDim === 'subject_class' && (($subjectId === null || $subjectId <= 0) || ($classId === null || $classId <= 0))) {
            throw new InvalidArgumentException('Missing required subject_id or class_id in authorization context.');
        }

        foreach ($this->scopes as $s) {
            $kind = $s['scope_kind'];
            if ($kind === 'all') {
                return true;
            }
            if ($kind === 'subject' && $subjectId !== null && (int)$s['subject_id'] === $subjectId) {
                return true;
            }
            if ($kind === 'class' && $classId !== null && (int)$s['class_id'] === $classId) {
                return true;
            }
            if ($kind === 'subject_class') {
                if ($scopeDim === 'subject' && $subjectId !== null && (int)$s['subject_id'] === $subjectId) {
                    return true;
                }
                if ($scopeDim === 'class' && $classId !== null && (int)$s['class_id'] === $classId) {
                    return true;
                }
                if (
                    $subjectId !== null && $classId !== null &&
                    (int)$s['subject_id'] === $subjectId &&
                    (int)$s['class_id'] === $classId
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Builds a safe parameterized SQL WHERE clause fragment (`1=1`, `0=1`, or `( ... OR ... )`).
     *
     * @param array<int, mixed> $params
     */
    public function toSql(?string $subjectCol, ?string $classCol, string $scopeDim, array &$params): string
    {
        if ($this->isAll) {
            return '1=1';
        }
        if ($this->scopes === []) {
            return '0=1';
        }

        $clauses = [];
        foreach ($this->scopes as $s) {
            $kind = $s['scope_kind'];
            if ($kind === 'all') {
                return '1=1';
            }
            if ($kind === 'subject' && $subjectCol !== null) {
                $clauses[] = "{$subjectCol} = ?";
                $params[] = (int)$s['subject_id'];
            } elseif ($kind === 'class' && $classCol !== null) {
                $clauses[] = "{$classCol} = ?";
                $params[] = (int)$s['class_id'];
            } elseif ($kind === 'subject_class') {
                if ($subjectCol !== null && $classCol !== null) {
                    $clauses[] = "({$subjectCol} = ? AND {$classCol} = ?)";
                    $params[] = (int)$s['subject_id'];
                    $params[] = (int)$s['class_id'];
                } elseif ($subjectCol !== null && $scopeDim === 'subject') {
                    $clauses[] = "{$subjectCol} = ?";
                    $params[] = (int)$s['subject_id'];
                } elseif ($classCol !== null && $scopeDim === 'class') {
                    $clauses[] = "{$classCol} = ?";
                    $params[] = (int)$s['class_id'];
                }
            }
        }

        return $clauses ? '(' . implode(' OR ', $clauses) . ')' : '0=1';
    }
}
