<?php

namespace App\Services;

use DateTimeImmutable;

/**
 * Converts immutable history snapshots to readable fields without loading
 * current master names or rewriting historic data.
 */
class ProjectSmoHistoryPresenter
{
    public static function eventLabel(string $action): string
    {
        return [
            'baseline_imported' => 'Existing requirement imported',
            'configuration_created' => 'Configuration created',
            'configuration_updated' => 'Configuration updated',
            'configuration_deactivated' => 'Configuration deactivated',
            'configuration_deleted' => 'Configuration deleted',
            'additional_created' => 'Additional posts requested',
            'calendar_allocation_created' => 'Calendar allocation created',
            'manual_status_change' => 'Status changed',
            'additional_updated' => 'Additional requirement updated',
            'additional_cancelled' => 'Additional requirement cancelled',
            'additional_timeline_sync' => 'Additional allocations synchronized',
            'timeline_period_synced' => 'Timeline period synchronized',
            'create_content' => 'Content created',
            'content_revised' => 'Content revised — approval required',
            'delete_content' => 'Content removed',
            'submit' => 'Submitted for approval',
            'withdraw' => 'Submission withdrawn',
            'approve' => 'Post approved',
            'request_changes' => 'Changes requested',
            'reject' => 'Post rejected',
            'schedule' => 'Post scheduled',
            'publish' => 'Post published',
            'cancel' => 'Post cancelled',
        ][$action] ?? ucfirst(str_replace('_', ' ', $action));
    }

    public static function eventColor(string $action): string
    {
        if (in_array($action, ['configuration_deleted', 'configuration_deactivated', 'additional_cancelled', 'delete_content', 'reject', 'cancel'], true)) {
            return '#DC2626';
        }
        if (in_array($action, ['configuration_created', 'additional_created', 'calendar_allocation_created', 'create_content', 'approve', 'publish'], true)) {
            return '#16A34A';
        }
        if (in_array($action, ['timeline_period_synced', 'additional_timeline_sync', 'baseline_imported'], true)) {
            return '#64748B';
        }
        return '#2563EB';
    }

    public static function subjectLabel(string $type): string
    {
        return [
            'configuration' => 'Recurring configuration',
            'additional_requirement' => 'Additional requirement',
            'timeline' => 'Project timeline',
        ][$type] ?? ucfirst(str_replace('_', ' ', $type));
    }

    /** Format known snapshot fields; null means that field was not recorded. */
    public static function fields(?array $snapshot): array
    {
        if (!$snapshot) {
            return [];
        }
        $out = [];
        $add = static function (string $label, $value) use (&$out) {
            if ($value !== null && $value !== '' && is_scalar($value)) {
                $out[$label] = (string) $value;
            }
        };
        $add('Platform', $snapshot['platform_name'] ?? (isset($snapshot['smo_platform_id']) ? '#'.$snapshot['smo_platform_id'] : null));
        $add('Content type', $snapshot['content_type_name'] ?? (isset($snapshot['smo_content_type_id']) ? '#'.$snapshot['smo_content_type_id'] : null));
        $singleDate = ($snapshot['scope'] ?? null) === 'date';
        $add('Allocation type', isset($snapshot['allocation_type']) ? ucfirst($snapshot['allocation_type']) : null);
        $date = $snapshot['allocated_date'] ?? null;
        if ($singleDate && !$date && !empty($snapshot['start_month'])) {
            $daysInSnapshot = self::arrayValue($snapshot['schedule_days'] ?? null);
            if (isset($daysInSnapshot[0])) {
                $date = substr($snapshot['start_month'], 0, 7).'-'.str_pad((string)(int)$daysInSnapshot[0],2,'0',STR_PAD_LEFT);
            }
        }
        $add('Allocated date', self::date($date));
        $add($singleDate ? 'Posts' : 'Monthly target', isset($snapshot['monthly_target'])
            ? (int) $snapshot['monthly_target'].($singleDate ? ' post (once)' : ' posts / month') : null);
        $add('Scheduling method', isset($snapshot['schedule_type'])
            ? (['fixed_dates' => 'Fixed dates', 'recurring_weekdays' => 'Recurring weekdays'][$snapshot['schedule_type']] ?? $snapshot['schedule_type'])
            : (array_key_exists('schedule_days', $snapshot) ? 'Fixed dates' : null));

        $rules = self::arrayValue($snapshot['schedule_rules'] ?? null);
        $days = self::arrayValue($rules['days'] ?? $snapshot['schedule_days'] ?? null);
        $weekdays = self::arrayValue($rules['weekdays'] ?? null);
        $occurrences = self::arrayValue($rules['occurrences'] ?? null);
        $lastDay = filter_var($rules['last_day'] ?? $snapshot['last_day'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (($snapshot['schedule_type'] ?? null) === 'recurring_weekdays' || $weekdays) {
            $names = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
            $ordinals = [1 => '1st', 2 => '2nd', 3 => '3rd', 4 => '4th', 5 => '5th'];
            $add('Posting weekdays', self::listValues($weekdays, $names));
            $add('Monthly occurrences', self::listValues($occurrences, $ordinals));
        } elseif ($days || $lastDay || array_key_exists('days', $rules) || array_key_exists('schedule_days', $snapshot)) {
            $values = self::listValues($days);
            $add('Posting days', implode(', ', array_filter([$values, $lastDay ? 'Last day' : null])));
        }

        $add('Scope', isset($snapshot['scope'])
            ? (['date' => 'Single date', 'month' => 'Single month', 'remaining' => 'Selected month onward', 'entire' => 'Entire active timeline'][$snapshot['scope']] ?? $snapshot['scope'])
            : null);
        $add('From month', self::date($snapshot['start_month'] ?? null, 'M Y'));
        $add('Through month', self::date($snapshot['end_month'] ?? null, 'M Y'));
        $add('Billing', isset($snapshot['billing_type'])
            ? (['paid' => 'Paid / chargeable', 'unpaid' => 'Unpaid / non-chargeable'][$snapshot['billing_type']] ?? $snapshot['billing_type'])
            : null);
        if (array_key_exists('is_active', $snapshot) && $snapshot['is_active'] !== null) {
            $add('Status', filter_var($snapshot['is_active'], FILTER_VALIDATE_BOOLEAN) ? 'Active' : 'Inactive');
        }
        $add('Timeline', $snapshot['timeline_name'] ?? null);
        $add('Start date', self::date($snapshot['start_date'] ?? null));
        $add('End date', self::date($snapshot['end_date'] ?? null));
        $add('Recorded requirement reason', $snapshot['reason'] ?? null);

        return $out;
    }

    public static function comparison(?array $before, ?array $after): array
    {
        $left = self::fields($before);
        $right = self::fields($after);
        $rows = [];
        foreach (array_unique(array_merge(array_keys($left), array_keys($right))) as $field) {
            $old = $left[$field] ?? null;
            $new = $right[$field] ?? null;
            $rows[] = ['field' => $field, 'before' => $old, 'after' => $new, 'changed' => $old !== $new];
        }
        return $rows;
    }

    public static function subjectTitle(?array $before, ?array $after): string
    {
        $snapshot = $after ?: ($before ?: []);
        if (!empty($snapshot['timeline_name'])) {
            return (string) $snapshot['timeline_name'];
        }
        return implode(' · ', array_filter([$snapshot['platform_name'] ?? null, $snapshot['content_type_name'] ?? null]));
    }

    private static function arrayValue($value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        return is_array($value) ? $value : [];
    }

    private static function listValues(array $values, array $labels = []): string
    {
        $values = array_values(array_unique(array_map('intval', array_filter($values, 'is_numeric'))));
        sort($values, SORT_NUMERIC);
        return implode(', ', array_map(fn ($value) => $labels[$value] ?? (string) $value, $values));
    }

    private static function date($value, string $format = 'd M Y'): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        $part = substr($value, 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $part)) {
            return $value;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $part);
        return $date && $date->format('Y-m-d') === $part ? $date->format($format) : $value;
    }
}
