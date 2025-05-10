<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 2016-08-21
 * Time: 09:40 AM
 */

namespace Baseline\Backpack\Model\Traits;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

trait Encryptable
{
    public function getAttribute($key)
    {
        $value = parent::getAttribute($key);

        if (in_array($key, $this->encryptable) && $value) {
            if(strlen($value) > 32) {
                $value = Crypt::decrypt($value);
            } else {
                Log::warning("Refusing to decrypt value for $key, it does not look like an encrypted value: ".strlen($value)." chars long (threshold: 32)");
            }
        }
        return $value;
    }

    public function setAttribute($key, $value)
    {
        if (in_array($key, $this->encryptable)) {
            $value = Crypt::encrypt($value);
        }

        return parent::setAttribute($key, $value);
    }
}
