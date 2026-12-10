<?php

namespace App\Models\Concerns;

use App\Support\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Writes every create, update and delete of the model to `audit_logs` with the
 * acting user, project, IP and before/after values. Query-builder bulk updates
 * bypass model events, so audited tables must be changed through models.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (Model $model) => Audit::modelEvent($model, 'created'));
        static::updated(fn (Model $model) => Audit::modelEvent($model, 'updated'));
        static::deleted(fn (Model $model) => Audit::modelEvent($model, 'deleted'));
    }

    public function auditAlias(): string
    {
        return Str::snake(class_basename($this));
    }

    /** Human name of the record in the audit log, e.g. a bill number. */
    public function auditLabel(): ?string
    {
        foreach (['bill_no', 'number', 'name', 'customer_name', 'title', 'code'] as $column) {
            $value = $this->getAttribute($column);
            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        return null;
    }

    /** The record whose history this change belongs to; null means itself. */
    public function auditSubject(): ?Model
    {
        return null;
    }

    public function auditProjectId(): ?int
    {
        $projectId = $this->getAttribute('project_id');
        if ($projectId !== null) {
            return (int) $projectId;
        }

        $subject = $this->auditSubject();

        return $subject && method_exists($subject, 'auditProjectId') ? $subject->auditProjectId() : null;
    }

    /** Columns that are noise in an audit trail for this model. */
    public function auditExclude(): array
    {
        return [];
    }
}
