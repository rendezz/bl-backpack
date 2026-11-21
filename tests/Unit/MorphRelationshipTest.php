<?php

namespace Baseline\Backpack\Tests\Unit;

use Baseline\Backpack\Helpers\JsonApi\JsonApiRequestHelper;
use Baseline\Backpack\Helpers\JsonApi\JsonApiResourceHelper;
use Baseline\Backpack\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;

class MorphPost extends Model
{
    protected $guarded = [];
}

class MorphVideo extends Model
{
    protected $guarded = [];
}

class MorphComment extends Model
{
    protected $guarded = [];

    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }
}

class MorphRelationshipTest extends TestCase
{
    private array $descriptors;

    protected function setUp(): void
    {
        parent::setUp();
        Relation::morphMap(['post' => MorphPost::class, 'video' => MorphVideo::class]);
        $this->descriptors = ['commentable' => JsonApiResourceHelper::describeRelation(new MorphComment(), 'commentable') + [
            'type' => null,
            'types' => ['post' => 'posts', 'video' => 'clips'],
            'method' => 'commentable',
        ]];
    }

    protected function tearDown(): void
    {
        Relation::morphMap([], false);
        parent::tearDown();
    }

    private function comment(array $attributes): MorphComment
    {
        return (new MorphComment())->forceFill($attributes + ['id' => 1]);
    }

    public function test_describes_a_morph_to_as_to_one_with_its_columns(): void
    {
        $descriptor = $this->descriptors['commentable'];
        $this->assertFalse($descriptor['many']);
        $this->assertSame(['foreign_key' => 'commentable_id', 'type_column' => 'commentable_type'], $descriptor['morph']);
    }

    public function test_linkage_comes_from_the_columns_without_a_query(): void
    {
        $resource = JsonApiResourceHelper::make($this->comment(['commentable_type' => 'video', 'commentable_id' => 7]), 'comments', null, null, [], 1, $this->descriptors);
        $this->assertSame(['type' => 'clips', 'id' => '7'], $resource['relationships']['commentable']['data']);
    }

    public function test_linkage_is_null_when_empty_or_unmapped(): void
    {
        $empty = JsonApiResourceHelper::make($this->comment(['commentable_type' => null, 'commentable_id' => null]), 'comments', null, null, [], 1, $this->descriptors);
        $this->assertNull($empty['relationships']['commentable']['data']);
        $unmapped = JsonApiResourceHelper::make($this->comment(['commentable_type' => 'secret', 'commentable_id' => 3]), 'comments', null, null, [], 1, $this->descriptors);
        $this->assertNull($unmapped['relationships']['commentable']['data']);
    }

    public function test_loaded_relation_uses_the_type_of_the_related_model(): void
    {
        $comment = $this->comment(['commentable_type' => 'post', 'commentable_id' => 2]);
        $comment->setRelation('commentable', (new MorphPost())->forceFill(['id' => 2]));
        $resource = JsonApiResourceHelper::make($comment, 'comments', null, null, [], 1, $this->descriptors);
        $this->assertSame(['type' => 'posts', 'id' => '2'], $resource['relationships']['commentable']['data']);
    }

    public function test_map_keys_may_be_model_classes(): void
    {
        $map = [MorphPost::class => 'a'];
        $this->assertSame(MorphPost::class, JsonApiResourceHelper::morphMapKeyOf(new MorphPost(), $map));
        $this->assertSame(MorphPost::class, JsonApiResourceHelper::morphMapKey(['post'], $map));
        $this->assertNull(JsonApiResourceHelper::morphMapKeyOf(new MorphVideo(), $map));
    }

    public function test_relationship_type_is_passed_as_input_for_the_rules(): void
    {
        $request = Request::create('/x', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/vnd.api+json',
            'HTTP_ACCEPT' => 'application/vnd.api+json',
        ], json_encode(['data' => ['type' => 'comments', 'attributes' => ['body' => 'hi'], 'relationships' => [
            'commentable' => ['data' => ['type' => 'post', 'id' => '5']],
        ]]]));
        $this->app->instance('request', $request);
        $rules = ['body' => 'required', 'commentable_id' => 'required', 'commentable_type' => 'in:post,video'];
        $this->assertNull(JsonApiRequestHelper::mergeInput('comments', false, null, $rules, [], 'jsonapi'));
        $this->assertSame('post', request()->input('commentable_type'));
        $this->assertSame('5', request()->input('commentable_id'));
    }
}
