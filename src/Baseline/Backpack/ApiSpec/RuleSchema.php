<?php

namespace Baseline\Backpack\ApiSpec;

/** Turns Laravel validation rules into the fields (and json schemas) a client has to send */
class RuleSchema
{
    /**
     * @param array<string, mixed> $rules the rules of a form request, by input name
     * @return array<string, array> fields by name: name, kind ('attribute' | 'to-one'), relation, required, schema
     */
    public static function fields(array $rules, ?string $foreignKey = null): array
    {
        $fields = [];
        foreach ($rules as $name => $ruleSet) {
            if (!is_string($name) || str_contains($name, '.') || str_contains($name, '*') || $name === $foreignKey) {
                continue;
            }
            $parsed = self::parse($ruleSet);
            $isRelation = str_ends_with($name, '_id') && strlen($name) > 3;
            $fields[$name] = [
                'name' => $name,
                'kind' => $isRelation ? 'to-one' : 'attribute',
                'relation' => $isRelation ? substr($name, 0, -3) : null,
                'required' => $parsed['required'],
                'schema' => $parsed['schema'],
            ];
            if ($parsed['confirmed']) {
                $fields[$name . '_confirmation'] = [
                    'name' => $name . '_confirmation',
                    'kind' => 'attribute',
                    'relation' => null,
                    'required' => $parsed['required'],
                    'schema' => $parsed['schema'],
                ];
            }
        }
        return $fields;
    }

    /** @return string[] the rules as "name" or "name:params" strings, whatever the rule set looks like */
    public static function normalise(mixed $ruleSet): array
    {
        $items = is_string($ruleSet) ? explode('|', $ruleSet) : (is_array($ruleSet) ? $ruleSet : [$ruleSet]);
        $rules = [];
        foreach ($items as $item) {
            try {
                if (is_string($item) || (is_object($item) && method_exists($item, '__toString'))) {
                    $rule = trim((string)$item);
                    if ($rule !== '') {
                        $rules[] = $rule;
                    }
                }
            } catch (\Throwable) {
                // rules which can't be turned into a string (closures, custom rule objects) say nothing we can use
            }
        }
        return $rules;
    }

    /** @return array{required: bool, confirmed: bool, schema: array} */
    public static function parse(mixed $ruleSet): array
    {
        $type = 'string';
        $schema = [];
        $required = false;
        $nullable = false;
        $confirmed = false;
        $limits = [];
        foreach (self::normalise($ruleSet) as $rule) {
            [$name, $parameters] = array_pad(explode(':', $rule, 2), 2, '');
            $name = strtolower($name);
            switch ($name) {
                case 'required':
                    $required = true;
                    break;
                case 'nullable':
                    $nullable = true;
                    break;
                case 'sometimes':
                    $required = false;
                    $nullable = true;
                    break;
                case 'integer':
                case 'int':
                    $type = 'integer';
                    break;
                case 'numeric':
                case 'decimal':
                    $type = $type == 'integer' ? 'integer' : 'number';
                    break;
                case 'boolean':
                case 'bool':
                    $type = 'boolean';
                    break;
                case 'array':
                    $type = 'array';
                    break;
                case 'email':
                    $schema['format'] = 'email';
                    break;
                case 'url':
                    $schema['format'] = 'uri';
                    break;
                case 'uuid':
                    $schema['format'] = 'uuid';
                    break;
                case 'date':
                    $schema['format'] = 'date';
                    break;
                case 'date_format':
                    $schema['format'] = preg_match('/[HhGgis]/', $parameters) ? 'date-time' : 'date';
                    break;
                case 'confirmed':
                    $confirmed = true;
                    $schema['format'] = 'password';
                    break;
                case 'in':
                    // a bare "in" has no values: free text, not a drop down with one empty option
                    if (trim($parameters) !== '') {
                        $schema['enum'] = array_map('strval', str_getcsv($parameters, ',', '"', ''));
                    }
                    break;
                case 'min':
                case 'max':
                    $limits[$name] = $parameters;
                    break;
                case 'between':
                    [$limits['min'], $limits['max']] = array_pad(explode(',', $parameters, 2), 2, null);
                    break;
            }
        }
        $schema = ['type' => $type] + $schema;
        if ($type == 'array') {
            $schema['items'] = (object)[];
        }
        foreach ($limits as $limit => $value) {
            if (!is_numeric($value)) {
                continue;
            }
            $value = $value + 0;
            $key = match ($type) {
                'integer', 'number' => $limit == 'min' ? 'minimum' : 'maximum',
                'array' => $limit == 'min' ? 'minItems' : 'maxItems',
                'string' => $limit == 'min' ? 'minLength' : 'maxLength',
                default => null,
            };
            if ($key) {
                $schema[$key] = $value;
            }
        }
        if (isset($schema['enum']) && in_array($type, ['integer', 'number'])) {
            $schema['enum'] = array_map(fn($v) => $v + 0, $schema['enum']);
        }
        if ($nullable) {
            $schema['nullable'] = true;
        }
        return ['required' => $required && !$nullable, 'confirmed' => $confirmed, 'schema' => $schema];
    }
}
