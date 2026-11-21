<?php

namespace Baseline\Backpack\Tests\Unit;

use Baseline\Backpack\Controller\JsonApi\JsonApiSupport;
use Baseline\Backpack\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BuilderStubModel extends Model
{
    protected $table = 'builder_stub_posts';
}

class BuilderStubController
{
    use JsonApiSupport;

    public function register(string $operation, array $relationships): void
    {
        $this->registerApiRelationships($operation, $relationships);
    }

    public function builders(string $operation): array
    {
        return $this->jsonApiRelationshipBuilders($operation);
    }

    public function relationships(string $operation): array
    {
        return $this->jsonApiRelationships($operation);
    }

    public function apply($relation, ?\Closure $builder)
    {
        return $this->jsonApiApplyBuilder($relation, $builder);
    }
}

class RelationshipBuilderTest extends TestCase
{
    public function test_hash_form_registers_the_controller_and_keeps_the_builder(): void
    {
        $controller = new BuilderStubController();
        $builder = fn ($query) => $query;
        $controller->register('show', [
            'posts' => ['controller' => 'post', 'builder' => $builder],
            'tags' => 'tag',
        ]);

        $this->assertSame(['posts' => 'post', 'tags' => 'tag'], $controller->relationships('show'));
        $this->assertSame(['posts' => $builder], $controller->builders('show'));
    }

    public function test_hash_form_without_builder_registers_no_builder(): void
    {
        $controller = new BuilderStubController();
        $controller->register('show', ['posts' => ['controller' => 'post']]);

        $this->assertSame(['posts' => 'post'], $controller->relationships('show'));
        $this->assertSame([], $controller->builders('show'));
    }

    public function test_builder_must_be_a_closure(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new BuilderStubController())->register('show', ['posts' => ['controller' => 'post', 'builder' => 'withTrashed']]);
    }

    public function test_hash_form_needs_a_controller_basename(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new BuilderStubController())->register('show', ['posts' => ['controller' => '', 'builder' => fn ($query) => $query]]);
    }

    public function test_the_builder_is_applied_to_the_relation_query(): void
    {
        $controller = new BuilderStubController();
        $query = (new BuilderStubModel())->newQuery();
        $applied = $controller->apply($query, fn (Builder $relation) => $relation->where('published', true));

        $this->assertSame($query, $applied);
        $this->assertStringContainsString('"published" = ?', $applied->toSql());
    }

    public function test_without_a_builder_the_relation_query_is_unchanged(): void
    {
        $controller = new BuilderStubController();
        $query = (new BuilderStubModel())->newQuery();

        $this->assertSame($query, $controller->apply($query, null));
        $this->assertStringNotContainsString('published', $query->toSql());
    }
}
