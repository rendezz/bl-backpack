<?php

namespace Baseline\Backpack\Tests\Unit;

use Baseline\Backpack\Helpers\JsonApi\JsonApiRequestHelper;
use Baseline\Backpack\Tests\TestCase;
use Illuminate\Http\Request;

class JsonApiRequestHelperTest extends TestCase
{
    private const JSON_API = 'application/vnd.api+json';

    private function send(string $method, array $body): void
    {
        $request = Request::create('/x', $method, [], [], [], [
            'CONTENT_TYPE' => self::JSON_API,
            'HTTP_ACCEPT' => self::JSON_API,
        ], json_encode($body));
        $this->app->instance('request', $request);
    }

    public function test_patch_with_json_api_media_type_is_a_partial_update(): void
    {
        $this->send('PATCH', []);
        $this->assertTrue(JsonApiRequestHelper::isPartialUpdate());
    }

    public function test_put_is_not_a_partial_update(): void
    {
        $this->send('PUT', []);
        $this->assertFalse(JsonApiRequestHelper::isPartialUpdate());
    }

    public function test_plain_patch_is_not_a_partial_update(): void
    {
        $this->app->instance('request', Request::create('/x', 'PATCH'));
        $this->assertFalse(JsonApiRequestHelper::isPartialUpdate());
    }

    public function test_narrow_rules_keeps_only_submitted_fields(): void
    {
        $rules = [
            'name' => 'required|string',
            'email' => 'required|email',
            'tags.*' => 'integer',
            'tags' => 'array',
        ];
        $narrowed = JsonApiRequestHelper::narrowRulesToInput($rules, ['name' => 'x', 'tags' => [1]]);
        $this->assertSame(['name', 'tags.*', 'tags'], array_keys($narrowed));
    }

    public function test_filter_input_by_rules_drops_unruled_keys(): void
    {
        $filtered = JsonApiRequestHelper::filterInputByRules(
            ['name' => 'a', 'secret' => 'b', 'address' => ['city' => 'c', 'other' => 'd']],
            ['name' => 'required', 'address.city' => 'string']
        );
        $this->assertSame(['name' => 'a', 'address' => ['city' => 'c']], $filtered);
    }

    public function test_filter_keeps_confirmation_of_confirmed_fields(): void
    {
        $input = ['password' => 'p', 'password_confirmation' => 'p'];
        $this->assertSame($input, JsonApiRequestHelper::filterInputByRules($input, ['password' => 'confirmed']));
        $this->assertSame(['password' => 'p'], JsonApiRequestHelper::filterInputByRules($input, ['password' => 'confirmed'], false));
    }

    public function test_merge_flattens_attributes_and_relationships(): void
    {
        $this->send('PATCH', ['data' => [
            'type' => 'post',
            'id' => '5',
            'attributes' => ['title' => 'T'],
            'relationships' => [
                'author' => ['data' => ['type' => 'user', 'id' => '9']],
                'tags' => ['data' => [['type' => 'tag', 'id' => '1'], ['type' => 'tag', 'id' => '2']]],
            ],
        ]]);
        $rules = ['title' => 'string', 'author_id' => 'integer', 'tags' => 'array'];

        $this->assertNull(JsonApiRequestHelper::mergeInput('post', true, 5, $rules, [], 'jsonapi'));
        $this->assertSame('T', request()->input('title'));
        $this->assertSame('9', request()->input('author_id'));
        $this->assertSame(['1', '2'], request()->input('tags'));
        $this->assertSame('5', (string)request()->input('id'));
    }

    public function test_to_one_null_relationship_clears_the_foreign_key(): void
    {
        $this->send('PATCH', ['data' => ['type' => 'post', 'id' => '5', 'relationships' => ['author' => ['data' => null]]]]);
        $this->assertNull(JsonApiRequestHelper::mergeInput('post', true, 5, ['author_id' => 'integer'], [], 'jsonapi'));
        $this->assertTrue(request()->has('author_id'));
        $this->assertNull(request()->input('author_id'));
    }

    public function test_empty_to_many_relationship_detaches_all(): void
    {
        $this->send('PATCH', ['data' => ['type' => 'post', 'id' => '5', 'relationships' => ['tags' => ['data' => []]]]]);
        $this->assertNull(JsonApiRequestHelper::mergeInput('post', true, 5, ['tags' => 'array'], [], 'jsonapi'));
        $this->assertSame([], request()->input('tags'));
    }

    public function test_omitted_fields_are_absent_from_the_merged_input(): void
    {
        $this->send('PATCH', ['data' => ['type' => 'post', 'id' => '5', 'attributes' => ['title' => 'T']]]);
        $rules = ['title' => 'string', 'body' => 'required', 'author_id' => 'required'];
        $this->assertNull(JsonApiRequestHelper::mergeInput('post', true, 5, $rules, [], 'jsonapi'));
        $this->assertFalse(request()->has('body'));
        $this->assertFalse(request()->has('author_id'));
    }

    public function test_type_mismatch_is_a_409(): void
    {
        $this->send('PATCH', ['data' => ['type' => 'other', 'id' => '5']]);
        $this->assertSame(409, JsonApiRequestHelper::mergeInput('post', true, 5, [], [], 'jsonapi')['status']);
    }

    public function test_id_mismatch_is_a_409_and_missing_id_a_400(): void
    {
        $this->send('PATCH', ['data' => ['type' => 'post', 'id' => '6']]);
        $this->assertSame(409, JsonApiRequestHelper::mergeInput('post', true, 5, [], [], 'jsonapi')['status']);
        $this->send('PATCH', ['data' => ['type' => 'post']]);
        $this->assertSame(400, JsonApiRequestHelper::mergeInput('post', true, 5, [], [], 'jsonapi')['status']);
    }

    public function test_unknown_attribute_is_a_400_with_pointer(): void
    {
        $this->send('PATCH', ['data' => ['type' => 'post', 'id' => '5', 'attributes' => ['nope' => 1]]]);
        $error = JsonApiRequestHelper::mergeInput('post', true, 5, ['title' => 'string'], [], 'jsonapi');
        $this->assertSame(400, $error['status']);
        $this->assertSame('/data/attributes/nope', $error['pointer']);
    }

    public function test_tenant_foreign_key_is_refused(): void
    {
        $this->send('PATCH', ['data' => ['type' => 'post', 'id' => '5', 'attributes' => ['tenant_id' => 2]]]);
        $error = JsonApiRequestHelper::mergeInput('post', true, 5, ['tenant_id' => 'integer'], [], 'jsonapi');
        $this->assertSame(403, $error['status']);
    }

    public function test_create_refuses_client_generated_ids(): void
    {
        $this->send('POST', ['data' => ['type' => 'post', 'id' => '1', 'attributes' => ['title' => 'T']]]);
        $error = JsonApiRequestHelper::mergeInput('post', false, null, ['title' => 'string'], [], 'jsonapi');
        $this->assertSame(403, $error['status']);
    }
}
