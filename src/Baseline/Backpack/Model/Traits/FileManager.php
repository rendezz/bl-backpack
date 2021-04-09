<?php


namespace Baseline\Backpack\Model\Traits;


use App\Models\Supplier;
use Baseline\Backpack\Helpers\TenantHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

trait FileManager
{

    /*
     * To use this trait, create a protected variable as follows
     *
        protected $files = [
            'tax_clearance_cert' => ['disk' => 'supplier', 'meta_field' => 'tax_stuff' ],
            'bbbee_cert' => ['disk' => 'supplier'],
            'csd_report' => ['disk' => 'supplier'],
            'cidb_report' => ['disk' => 'supplier'],
        ];
     *
     * Then create the camel case file methods for uploading the files (it pulls the filename from the camelcase method)
     *
        public function setCsdReportAttribute($value)
        {
            $this->setFileValue($value);
        }
     *
     *  meta_field defaults to $key."_meta" from the array.  If this field exists in $casts, it will put meta data in there such as
     *  filename, mimetype and size which will be retrievable like
     *  $object->csd_report_meta['filename']
     *  etc.
     */

    /*
     * add the $files variable
     */

    public static function bootFileManager()
    {
        static::deleted(function ($obj) {
            if (property_exists($obj, 'files')) {
                foreach ($obj->files as $name => $info) {
                    if ($obj->{$name}) {
                        Storage::disk($info['disk'])->delete($obj->{$name});
                    }
                }
            }
        });
    }

    public function setFileValue($value, $attribute_name = null)
    {
        if (!$attribute_name) $attribute_name = Str::snake(preg_replace('/set(.*)?Attribute/', '$1', debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function']));
        if (request()->hasFile($attribute_name) && $this->files[$attribute_name] ?? null) {
            $fileinfo = $this->files[$attribute_name];
            $meta = $fileinfo['meta_field'] ?? $attribute_name . '_meta';
            $file = request()->file($attribute_name);
            $disk = $fileinfo['disk'];
            $destination_path = "/" . TenantHelper::currentTenantId();

            if ($this->casts[$meta] ?? null) {
                $this->{$meta} = [
                    'filename' => $file->getClientOriginalName(),
                    'mimetype' => $file->getMimeType() ?? '',
                    'size' => $file->getSize()
                ];
            }
            $this->uploadFileToDisk($value, $attribute_name, $disk, $destination_path);
        }

    }

}
