<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class Audit
{
    /** Never written to the audit log, on any model. */
    private const ALWAYS_EXCLUDED = ['created_at', 'updated_at', 'password', 'remember_token'];

    /**
     * Audited record types: label shown in the UI and the roles allowed to read
     * their history. Child rows (bill lines, payments…) inherit their parent's.
     *
     * @var array<string, array{label: string, roles: list<string>}>
     */
    public const MODULES = [
        'supplier_bill' => ['label' => 'Supplier bill', 'roles' => [Role::KS, Role::MC]],
        'supplier_bill_line' => ['label' => 'Supplier bill line', 'roles' => [Role::KS, Role::MC]],
        'supplier_bill_document' => ['label' => 'Invoice file', 'roles' => [Role::KS, Role::MC]],
        'delivery' => ['label' => 'Delivery', 'roles' => [Role::KS, Role::MC, Role::GJ, Role::RM]],
        'delivery_attachment' => ['label' => 'Delivery photo', 'roles' => [Role::KS, Role::MC, Role::GJ, Role::RM]],
        'agreed_rate' => ['label' => 'Agreed rate', 'roles' => [Role::KS, Role::MC]],
        'complaint' => ['label' => 'Complaint', 'roles' => [Role::PS, Role::RM, Role::MC, Role::GJ]],
        'complaint_attachment' => ['label' => 'Complaint photo', 'roles' => [Role::PS, Role::RM, Role::MC, Role::GJ]],
        'enquiry' => ['label' => 'Enquiry', 'roles' => [Role::PS, Role::MC]],
        'booking' => ['label' => 'Booking', 'roles' => [Role::PS, Role::MC, Role::KS]],
        'booking_payment' => ['label' => 'Booking payment', 'roles' => [Role::PS, Role::MC, Role::KS]],
        'booking_refund' => ['label' => 'Booking refund', 'roles' => [Role::PS, Role::MC, Role::KS]],
        'booking_note' => ['label' => 'Booking note', 'roles' => [Role::PS, Role::MC, Role::KS]],
        'flat' => ['label' => 'Flat', 'roles' => [Role::MC, Role::KS, Role::PS]],
        'project' => ['label' => 'Project', 'roles' => [Role::MC]],
        'user' => ['label' => 'User', 'roles' => [Role::MC]],
        'supplier' => ['label' => 'Supplier', 'roles' => [Role::MC, Role::KS]],
        'material' => ['label' => 'Material', 'roles' => [Role::MC, Role::KS]],
        'project_material_plan' => ['label' => 'Material plan', 'roles' => [Role::MC, Role::KS]],
        'unload_location' => ['label' => 'Unload spot', 'roles' => [Role::MC]],
        'labour_contractor' => ['label' => 'Labour contractor', 'roles' => [Role::MC, Role::RM]],
        'complaint_type' => ['label' => 'Complaint type', 'roles' => [Role::MC]],
        'payment_mode' => ['label' => 'Payment mode', 'roles' => [Role::MC, Role::KS]],
        'project_expense' => ['label' => 'Site expense', 'roles' => [Role::MC, Role::KS]],
        'project_expense_attachment' => ['label' => 'Expense receipt', 'roles' => [Role::MC, Role::KS]],
        'expense_category' => ['label' => 'Expense category', 'roles' => [Role::MC]],
    ];

    public static function moduleLabel(string $alias): string
    {
        return self::MODULES[$alias]['label'] ?? Str::headline($alias);
    }

    public static function canView(string $alias, User $user): bool
    {
        $roles = self::MODULES[$alias]['roles'] ?? [Role::MC];

        return $user->hasRole(...$roles);
    }

    /** Called by the Auditable trait for created / updated / deleted. */
    public static function modelEvent(Model $model, string $event): void
    {
        $excluded = [...self::ALWAYS_EXCLUDED, ...$model->getHidden(), ...$model->auditExclude()];
        $old = null;
        $new = null;

        if ($event === 'created') {
            $new = self::normalize($model, self::only($model->getAttributes(), $excluded));
        } elseif ($event === 'deleted') {
            $old = self::normalize($model, self::only($model->getRawOriginal(), $excluded));
        } else {
            $keys = array_diff(array_keys($model->getChanges()), $excluded);
            if ($keys === []) {
                return;
            }
            $old = [];
            $new = [];
            foreach ($keys as $key) {
                $old[$key] = $model->getRawOriginal($key);
                $new[$key] = $model->getAttributes()[$key] ?? null;
            }
            $old = self::normalize($model, $old);
            $new = self::normalize($model, $new);
        }

        self::record($model, $event, $old, $new);
    }

    /** Stored values are raw (e.g. "0"/"1"); apply scalar casts so before and after compare like for like. */
    private static function normalize(Model $model, array $values): array
    {
        foreach ($values as $key => $value) {
            if ($value === null) {
                continue;
            }
            if ($model->hasCast($key, ['bool', 'boolean'])) {
                $values[$key] = (bool) $value;
            } elseif ($model->hasCast($key, ['int', 'integer'])) {
                $values[$key] = (int) $value;
            }
        }

        return $values;
    }

    /**
     * Records a business event that is not a plain column change, e.g. which
     * projects a user can access, or which deliveries a bill covers.
     */
    public static function record(Model $model, string $event, ?array $old = null, ?array $new = null): void
    {
        $subject = method_exists($model, 'auditSubject') ? ($model->auditSubject() ?? $model) : $model;
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        AuditLog::query()->create([
            'user_id' => Auth::id(),
            'project_id' => method_exists($model, 'auditProjectId') ? $model->auditProjectId() : null,
            'event' => $event,
            'auditable_type' => self::aliasOf($model),
            'auditable_id' => $model->getKey(),
            'subject_type' => self::aliasOf($subject),
            'subject_id' => $subject->getKey(),
            'label' => method_exists($subject, 'auditLabel') ? Str::limit((string) $subject->auditLabel(), 190, '') ?: null : null,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? (Str::limit((string) $request->userAgent(), 255, '') ?: null) : null,
        ]);
    }

    public static function aliasOf(Model $model): string
    {
        return method_exists($model, 'auditAlias') ? $model->auditAlias() : Str::snake(class_basename($model));
    }

    private static function only(array $attributes, array $excluded): array
    {
        return array_diff_key($attributes, array_flip($excluded));
    }
}
