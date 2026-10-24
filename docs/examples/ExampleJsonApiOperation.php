<?php

namespace App\Http\Controllers\Operations;

use Baseline\Backpack\Controller\BaselineCoreController;
use Baseline\Backpack\Controller\CrudSecurity;
use Baseline\Backpack\Controller\JsonApi\JsonApiSupport;
use Baseline\Backpack\Helpers\ClassHelper;
use Baseline\Backpack\Helpers\ControllerHelper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;

/**
 * The form request of the example operation. It is registered with registerApiRequest(), so the api spec documents the
 * request body from these rules and the operation validates against it with validateApiRequest().
 */
class ExampleArchiveRequest extends FormRequest
{
    public function authorize(): bool
    {
        // access is checked by the operation itself (checkAccessOrFail)
        return true;
    }

    public function rules(): array
    {
        return [
            'archived_at' => ['nullable', 'date'],
        ];
    }
}

/**
 * Example: a custom, JSON:API only operation named "example" that archives an entry.
 *
 * Route:  POST {route}/{id}/example   (browser and api, api mirrored when bl-backpack.api.enabled)
 * Body: a JSON:API document of the resource type, {"data": {"type": "...", "attributes": {"archived_at": "2026-01-31"}}};
 * attributes.archived_at is optional and defaults to now.
 * Answers 200 with the JSON:API document of the archived entry, 415 for non JSON:API requests,
 * 403 when the operation registers no attributes for the request (only the id is exposed), 409 when a veto applies,
 * 400 for an invalid document and 422 when the body fails the rules of ExampleArchiveRequest.
 *
 * Assumes the model has a fillable `archived_at` column.
 *
 * Usage in a controller:
 *   use App\Http\Controllers\Operations\ExampleJsonApiOperation;
 *
 *   class InvoiceCrudController extends CrudController
 *   {
 *       use ExampleJsonApiOperation;
 *   }
 *
 * Backpack calls setup{TraitNameWithoutOperation}Routes() for each operation trait,
 * so this trait is wired through setupExampleJsonApiRoutes(). Backpack runs
 * setupExampleDefaults() before setup() and setupExampleOperation() after it,
 * because the operation name is 'example'.
 */
trait ExampleJsonApiOperation
{
    use CrudSecurity;
    use BaselineCoreController;
    use JsonApiSupport;

    /**
     * Registers the browser route, the api route and the api documentation.
     *
     * @param $segment
     * @param $routeName
     * @param $controller
     */
    protected function setupExampleJsonApiRoutes($segment, $routeName, $controller)
    {
        $config = ControllerHelper::getControllerConfigByBasename($routeName);
        $entity = $this->jsonApiEntityName($routeName);
        $this->registerApiDocumentation('example', "Archives the {$entity} resource identified by its route parameter.");

        Route::post($config['route'] . '/{' . $routeName . '}/example', [
            'as'        => $routeName . '.example',
            'uses'      => $controller . '@example',
            'operation' => 'example',
        ]);

        ControllerHelper::setupApiRoute(
            'post',
            $routeName,
            $controller,
            'example',
            '/{' . $routeName . '}/example',
            'example',
            'example',
            [],
            null,
            $this->apiDocumentation('example'),
            $this->apiDocumentation()
        );
    }

    /**
     * Registers the attributes exposed by the 'example' operation in the JSON:API document. An operation without a
     * registration exposes only its id. The third argument documents json schema types for attributes which
     * aren't model columns (or whose type should differ from the column), keyed by attribute name.
     */
    protected function setupExampleDefaults()
    {
        $this->registerApiAttributes('example', [
            'id',
            'name',
            'archived_at',
            'is_archived' => fn ($entry) => $entry->archived_at !== null,
        ], [
            'is_archived' => ['type' => 'boolean'],
        ], false); // false: the operation returns a single entry (the default for anything but 'list')

        // The form request of the operation. The api spec documents the request body from its rules, and the
        // operation validates against it with validateApiRequest() (see example())
        $this->registerApiRequest('example', ExampleArchiveRequest::class);
    }

    /**
     * Example specific setup, only runs when the current operation is 'example'.
     * Use it for crud settings that only this operation needs (fields, vetos, hooks).
     */
    protected function setupExampleOperation()
    {
        // addVeto() registers for the current operation, which is 'example' here
        $this->addVeto(
            fn ($entry) => $entry->archived_at !== null,
            'This entry is already archived.'
        );
    }

    public function example($id)
    {
        // 1. Same access check as every other operation (the 'example' permission is checked here)
        $this->checkAccessOrFail();

        // 2. This operation only exists for JSON:API clients, browser requests are refused with 415
        $this->not_json_abort();

        // 3. Refuses sensitive attributes registered for this operation, see JsonApiSupport::jsonApiGate()
        if ($error = $this->jsonApiGate()) return $error;

        // 4. Vetos registered for the 'example' operation, answered as 409 for api requests
        if (($return = $this->checkVetos()) !== null) return $return;

        // 5. Validates the body against the form request registered for this operation, returns the validated input
        $input = $this->validateApiRequest();

        // Remember, the $id from a nested route is not reliable, use the current entry
        $entry = $this->crud->getCurrentEntry();

        ClassHelper::callIfExists($this, 'before_example', $entry);
        try {
            $entry->update(['archived_at' => $input['archived_at'] ?? now()]);
            $result = $this->jsonApiEntryResponse($entry->refresh());

            // To return a collection of responses instead of a single entry, pass the models to the collection helper:
            // $result = $this->jsonApiCollectionEntriesResponse($this->crud->query->get());
        } catch (\Exception $e) {
            ClassHelper::callIfExists($this, 'after_example', $entry, null, false, $e);
            throw $e;
        }

        // after_example may replace the response, as in the other operations
        return ClassHelper::callIfExists($this, 'after_example', $entry, $result, true, null)
            ?? $result;
    }
}
