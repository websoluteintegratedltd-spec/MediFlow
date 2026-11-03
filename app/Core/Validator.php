<?php
declare(strict_types=1);

namespace MediFlow\Core;

/**
 * Small rule-based validator. Rules: required, email, url, phone, min:n, max:n, in:a,b,
 * timezone, confirmed (expects {field}_confirmation), date_format, alpha_dash, nullable-by-default.
 */
final class Validator
{
    private array $errors = [];

    public function __construct(private array $data, private array $rules, private array $labels = [])
    {
    }

    public static function make(array $data, array $rules, array $labels = []): Validator
    {
        $v = new Validator($data, $rules, $labels);
        $v->run();
        return $v;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    private function run(): void
    {
        foreach ($this->rules as $field => $ruleString) {
            $value = $this->data[$field] ?? null;
            $value = is_string($value) ? trim($value) : $value;
            $label = $this->labels[$field] ?? ucfirst(str_replace('_', ' ', $field));
            $rules = is_array($ruleString) ? $ruleString : explode('|', $ruleString);
            $empty = $value === null || $value === '';

            foreach ($rules as $rule) {
                [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
                if ($name !== 'required' && $empty) {
                    continue;
                }
                $error = match ($name) {
                    'required'   => $empty ? "$label is required." : null,
                    'email'      => filter_var($value, FILTER_VALIDATE_EMAIL) ? null : "$label must be a valid email address.",
                    'url'        => (filter_var($value, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', (string) $value)) ? null : "$label must be a valid http(s) URL.",
                    'phone'      => preg_match('/^\+?[0-9 ()\-]{7,20}$/', (string) $value) ? null : "$label must be a valid phone number.",
                    'min'        => mb_strlen((string) $value) >= (int) $arg ? null : "$label must be at least $arg characters.",
                    'max'        => mb_strlen((string) $value) <= (int) $arg ? null : "$label may not exceed $arg characters.",
                    'in'         => in_array((string) $value, explode(',', (string) $arg), true) ? null : "$label has an invalid value.",
                    'timezone'   => in_array((string) $value, \DateTimeZone::listIdentifiers(), true) ? null : "$label must be a valid time zone.",
                    'confirmed'  => ((string) $value === (string) ($this->data[$field . '_confirmation'] ?? '')) ? null : "$label confirmation does not match.",
                    'alpha_dash' => preg_match('/^[A-Za-z0-9_\-]+$/', (string) $value) ? null : "$label may only contain letters, numbers, dashes and underscores.",
                    'integer'    => filter_var($value, FILTER_VALIDATE_INT) !== false ? null : "$label must be a whole number.",
                    'date'       => valid_date((string) $value) ? null : "$label must be a valid date.",
                    'not_future' => (valid_date((string) $value) && (string) $value <= local_now()->format('Y-m-d')) ? null : "$label cannot be in the future.",
                    'time'       => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $value) ? null : "$label must be a valid time (HH:MM).",
                    default      => throw new \InvalidArgumentException("Unknown validation rule: $name"),
                };
                if ($error !== null) {
                    $this->errors[$field] = $error;
                    break;
                }
            }
        }
    }
}
