<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 26/04/2020
 * Time: 00:30
 */

namespace Baseline\Backpack\Operations;


use Baseline\Backpack\Controller\CrudSecurity;
use Baseline\Backpack\Controller\JsonApi\JsonApiSecretSupport;
use Baseline\Backpack\Helpers\ClassHelper;
use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\Helpers\JsonApi\JsonApiRequestHelper;
use Baseline\Backpack\Responses\JsonApi\JsonApiResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

trait SecretOperation
{
    use CrudSecurity;
    use JsonApiSecretSupport;

    private $secret_attribute = "secret";

    /**
     * @param mixed $secret_attribute
     */
    public function setSecretAttribute($secret_attribute)
    {
        $this->secret_attribute = $secret_attribute;
    }


    public function getSecretAttribute() {
        return $this->secret_attribute;
    }

    /**
     * @param $segment
     * @param $routeName
     * @param $controller
     */
    protected function setupSecretRoutes($segment, $routeName, $controller)
    {
        $config = ControllerHelper::getControllerConfigByBasename($routeName);
        $entity = $this->jsonApiEntityName($routeName);
        $this->registerApiDocumentation('secret', "Returns the configured secret value for the {$entity} resource when sensitive API access is explicitly allowed.");
        Route::get($config['route'].'/{'.$routeName.'}/secret', [
            'as'        => $routeName.'.secret',
            'uses'      => $controller.'@secret',
            'operation' => 'secret',
        ]);

        ControllerHelper::setupApiRoute('get', $routeName, $controller, 'secret', '/{' . $routeName . '}/secret', 'secret', 'secret', [], null, $this->apiDocumentation('secret'), $this->apiDocumentation());
    }


    public function secret() {
        // Check access
        $this->checkAccessOrFail();
        // revealing a secret through the api has to be a conscious decision, list the attribute in $crud_config['json_api_allow_sensitive']
        if (JsonApiRequestHelper::isJsonApi() && !$this->jsonApiAllowsSensitive($this->getSecretAttribute())) {
            return JsonApiResponse::error(403, 'Forbidden', 'This secret is not available through the API');
        }
        // get current entry
        $object = $this->crud->getCurrentEntry();
        // get the secret
        ClassHelper::callIfExists($this,'before_secret',$this->getId());
        if($object) {
            $result = response()->json(['secret' => $object->{$this->getSecretAttribute()}]);
            return ClassHelper::callIfExists($this,'after_secret',$this->getId(),$result,$this->isSuccessful($result),null)
                ?? $result;
        } else {
            if($result = ClassHelper::callIfExists($this,'after_secret',$this->getId(),null,false,null)) {
                return $result;
            }
        }
        abort(404);

    }
}
