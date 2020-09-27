<?php


namespace Baseline\Backpack\Middleware;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use JsonSchema\Constraints\Constraint;
use JsonSchema\Validator;

class CheckJsonSchema
{
    private $errors = [];

    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @param  string|null  $guard
     * @return mixed
     */
    public function handle($request, \Closure $next, $guard = null)
    {
        $type = Route::getCurrentRoute()->getName();
        $body = $request->getContent();
        if(!$this->validateRequestReturnErrors($type,json_decode($body))) {
            return response()->json([ 'errors' => $this->errors ],400);
        }
        return $next($request);
    }

    /**
     * @param $type
     * @param $json
     */
    protected function validateRequestReturnErrors($type, $request)
    {
        // Check against schema
        $schema_file = base_path("/app/Schema/Admin/$type.schema");
        if (!file_exists($schema_file)) {
            Log::error("Failed to process message of type $type, it has no schema in app/Schema/Admin");
            $this->errors[] = ['message' => 'Server Error', 'code' => 'UNKNOWN_ERROR'];
            return false;
        }
        $schemaString = file_get_contents($schema_file);
        $schema = json_decode($schemaString);
//        Log::debug(print_r($schema,true));
        $validator = new Validator();
        $validator->validate($request, $schema, Constraint::CHECK_MODE_APPLY_DEFAULTS);
        if(!$validator->isValid()) {
            $this->errors = [];
            foreach ($validator->getErrors() as $error) {
                $this->errors[] = collect($error)->only(['message','property','constraint'])->toArray();
                Log::warning("Problem validating $type api request ".json_encode($request)." : ".$error['pointer'] . " : ". $error['message']);
            }
            return false;
        }
        return true;
    }
}
