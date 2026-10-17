<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 26/04/2020
 * Time: 00:30
 */

namespace Baseline\Backpack\Operations;

use Baseline\Backpack\Controller\BaselineCoreController;
use Baseline\Backpack\Controller\CrudSecurity;
use Baseline\Backpack\Controller\JsonApiSupport;
use Baseline\Backpack\Helpers\ClassHelper;
use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\Helpers\LogHelper;
use Baseline\Backpack\JsonApi\JsonApiRequest;
use Baseline\Backpack\Responses\JsonApi\JsonApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

trait UpdateOperation
{
    use CrudSecurity;
    use BaselineCoreController;
    use JsonApiSupport;

    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation {
        update as backpackUpdate;
        edit as backpackEdit;
    }

    /**
     * We need to override this method because it uses {id} as a parameter name, this doesn't work for nested parameters
     * Check this everytime for updated methods
     *
     * @param $segment
     * @param $routeName
     * @param $controller
     */
    protected function setupUpdateRoutes($segment, $routeName, $controller)
    {
        $config = ControllerHelper::getControllerConfigByBasename($routeName);
        Route::get($config['route'].'/{'.$routeName.'}/edit', [
            'as'        => $routeName.'.edit',
            'uses'      => $controller.'@edit',
            'operation' => 'update',
        ]);

        Route::put($config['route'].'/{'.$routeName.'}', [
            'as'        => $routeName.'.update',
            'uses'      => $controller.'@update',
            'operation' => 'update',
        ]);

        // The api doesn't need the edit method, since it is just a form, but we do need the update method
        ControllerHelper::setupApiRoute('patch', $routeName, $controller, 'update', '/{' . $routeName . '}', 'update', 'update');
    }

    public function edit($id) {
        // Check access
        $this->checkAccessOrFail();
        // Save the return address if we need to
        $this->saveReturnAddress($this->crud->getCurrentEntryId());
        // Stop the ui from printing "Back to list"
        $this->crud->denyAccess('list');
        // Prep the javascript helpers for the various fields/options
        $this->prepareJavascriptHelpers();
        // Set the heading
        if(!$this->crud->getHeading()) $this->crud->setHeading($this->crud->getCurrentEntry()->name);
        // Set the subheading
        if(!$this->crud->getSubHeading()) $this->crud->setSubHeading($this->subheading ?? 'Edit');
        // Set the breadcrumbs
        $this->data['breadcrumbs'] = $this->getBreadcrumbs();
        // Run the backpack edit
        ClassHelper::callIfExists($this,'before_edit',$id);
        try {
            $result = $this->backpackEdit($id);
        } catch (\Exception $e) {
            ClassHelper::callIfExists($this,'after_edit',$id,null,false,$e);
            throw $e;
        }
        return ClassHelper::callIfExists($this,'after_edit',$id,$result,true,null)
            ?? $result;
    }

    public function update() {
        // Check access
        $this->checkAccessOrFail();
        if ($this->isJsonApi()) return $this->updateJsonApi();
        return $this->updateEntry();
    }

    /**
     * The JSON:API flavour of update: same vetos, preparation, validation and hooks,
     * but answers with a JSON:API document (200) or JSON:API errors (422 for validation failures)
     */
    public function updateJsonApi()
    {
        $rules = null;
        // Convert the JSON:API payload into normal input
        if ($error = $this->prepareJsonApiInput(true, $rules)) return $error;
        $previousStrippedRequest = $this->crud->getOperationSetting('strippedRequest');
        $keyName = $this->crud->model->getKeyName();
        $this->crud->setOperationSetting('strippedRequest', static function ($request) use ($rules, $keyName) {
            $input = JsonApiRequest::filterInputByRules($request->json()->all(), $rules, false);
            unset($input[$keyName]);
            return $input;
        }, 'update');
        try {
            $result = $this->updateEntry();
        } catch (ValidationException $e) {
            return JsonApiResponse::validationError($e->validator);
        } finally {
            $this->crud->setOperationSetting('strippedRequest', $previousStrippedRequest, 'update');
        }
        // vetos and after_update hooks may answer with their own response
        if ($result instanceof JsonResponse || !$this->crud->entry) return $result;
        return $this->jsonApiEntryResponse($this->crud->entry);
    }

    protected function updateEntry() {
        // check vetos
        if(($return = $this->checkVetos()) !== null) return $return;
        // Double check the id matches the route's id (route id is checked for security)
        if($this->getId() != request()->input('id')) {
            LogHelper::hack("Hack attempt, trying to edit an id [".request()->input('id')."] that differs from the route's id [".$this->getId()."]");
            abort(403);
        }
        // process transforms
        $this->processTransforms();
        // Encrypt the encrypted fields
        $this->prepareEncryptedFieldsForDB();
        // Add in the default fields
        $this->prepareDefaultFieldsForDB();
        // Add in the preset fields
        $this->preparePresetFieldsForDB();
        // Add missing or implied fields
        $this->prepareImpliedFieldsForDB();
        // Fix the confimed passwords which are stored in fake fields
        $this->fixConfirmedPasswordsInFakeFields();
        // fix encryptable for fake fields
        $this->applyEncryptableOnFakeFields();
        // Run the backpack update
        ClassHelper::callIfExists($this,'before_update',$this->getId());
        try {
            $result = $this->backpackUpdate();
        } catch (\Exception $e) {
            ClassHelper::callIfExists($this,'after_update',$this->getId(),null,false,$e);
            throw $e;
        }
        return ClassHelper::callIfExists($this,'after_update',$this->getId(),$result,$this->isSuccessful($result),null)
            ?? $result;
    }

}
