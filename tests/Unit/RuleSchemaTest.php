<?php

namespace Baseline\Backpack\Tests\Unit;

use Baseline\Backpack\ApiSpec\RuleSchema;
use PHPUnit\Framework\TestCase;

class RuleSchemaTest extends TestCase
{
    public function test_required_attribute_and_to_one_relationship(): void
    {
        $fields = RuleSchema::fields(['title' => 'required|string', 'author_id' => 'required|integer']);
        $this->assertSame('attribute', $fields['title']['kind']);
        $this->assertTrue($fields['title']['required']);
        $this->assertSame('to-one', $fields['author_id']['kind']);
        $this->assertSame('author', $fields['author_id']['relation']);
    }

    public function test_nullable_fields_are_not_required(): void
    {
        $this->assertFalse(RuleSchema::fields(['title' => 'required|nullable|string'])['title']['required']);
    }

    public function test_confirmed_adds_a_confirmation_field(): void
    {
        $this->assertArrayHasKey('password_confirmation', RuleSchema::fields(['password' => 'required|confirmed']));
    }

    public function test_nested_wildcard_and_foreign_key_rules_are_skipped(): void
    {
        $fields = RuleSchema::fields(['tags.*' => 'integer', 'a.b' => 'string', 'tenant_id' => 'integer'], 'tenant_id');
        $this->assertSame([], $fields);
    }

    public function test_normalise_handles_strings_and_arrays(): void
    {
        $this->assertSame(['required', 'max:5'], RuleSchema::normalise('required|max:5'));
        $this->assertSame(['required', 'max:5'], RuleSchema::normalise(['required', 'max:5']));
    }
}
