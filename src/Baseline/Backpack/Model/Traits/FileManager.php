<?php


namespace Baseline\Backpack\Model\Traits;


use App\Models\Supplier;
use Baseline\Backpack\Helpers\TenantHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

trait FileManager
{

    /*
     * To use this trait, create a protected variable as follows
     *
        protected $files = [
            'tax_clearance_cert' => ['disk' => 'supplier', 'meta_field' => 'tax_stuff', 'multiple' => true ],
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
     *  $object->tax_stuff[0]['filename']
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

    public function setFileValue($value, $attribute_name = null, $path = "")
    {
        // auto detect attribute name
        if (!$attribute_name) $attribute_name = Str::snake(preg_replace('/set(.*)?Attribute/', '$1', debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function']));

        if ($this->files[$attribute_name] ?? null) {
            $fileinfo = $this->files[$attribute_name];
            $meta = $fileinfo['meta_field'] ?? $attribute_name . '_meta';
            $disk = $fileinfo['disk'];
            $multiple = $fileinfo['multiple'] ?? false;
            $destination_path = "/" . TenantHelper::currentTenantId() . ($path ? (Str::startsWith($path, "/") ? $path : "/$path") : "");

            $meta_value = null;
            $has_meta = false;
            if ($this->casts[$meta] ?? null) {
                $meta_value = $this->{$meta};
                $has_meta = true;
            }

            // now fork to single or multiple
            if ($multiple) {
                $meta_value = $this->setMultipleFileValue($attribute_name, $disk, $destination_path, $meta_value);
            } else {
                $meta_value = $this->setSingleFileValue($value, $attribute_name, $disk, $destination_path);
            }
            if ($has_meta) {
                $this->{$meta} = $meta_value ?? [];
            }
        }
    }

    private function setSingleFileValue($value, $attribute_name, $disk, $destination_path)
    {
        if (request()->hasFile($attribute_name)) {
            $file = request()->file($attribute_name);

            $meta = [
                'filename' => $file->getClientOriginalName(),
                'mimetype' => $file->getMimeType() ?? '',
                'size' => $file->getSize()
            ];

            $this->uploadFileToDisk($value, $attribute_name, $disk, $destination_path);

            return $meta;
        }
        return null;
    }


    private function setMultipleFileValue($attribute_name, $disk, $destination_path, $meta_value)
    {
        $meta_value = $meta_value ?? [];

        // the below is lifted from HasFileUploads trait from backpack
        if (!is_array($this->{$attribute_name})) {
            $attribute_value = json_decode($this->{$attribute_name}, true) ?? [];
        } else {
            $attribute_value = $this->{$attribute_name};
        }
        $files_to_clear = request()->get('clear_' . $attribute_name);

        // if a file has been marked for removal,
        // delete it from the disk and from the db
        if ($files_to_clear) {
            foreach ($files_to_clear as $key => $filename) {
                \Storage::disk($disk)->delete($filename);
                $attribute_value = Arr::where($attribute_value, function ($value, $key) use ($filename) {
                    return $value != $filename;
                });
                $meta_value = Arr::where($meta_value, function ($value, $key) use ($filename) {
                    return $value['filename_in_storage'] != $filename;
                });
            }
        }

        // if a new file is uploaded, store it on disk and its filename in the database
        if (request()->hasFile($attribute_name)) {
            foreach (request()->file($attribute_name) as $file) {
                if ($file->isValid()) {
                    if ($file->isValid()) {
                        // 1. Generate a new file name
                        $new_file_name = md5($file->getClientOriginalName() . random_int(1, 9999) . time()) . '.' . $file->getClientOriginalExtension();

                        // 2. Move the new file to the correct path
                        $file_path = $file->storeAs($destination_path, $new_file_name, $disk);

                        // 3. Add the public path to the database
                        $attribute_value[] = $file_path;

                        // 4. Update the meta info
                        $meta_value[] = [
                            'filename_in_storage' => $file_path,
                            'filename' => $file->getClientOriginalName(),
                            'mimetype' => $file->getMimeType() ?? '',
                            'size' => $file->getSize()
                        ];
                    }
                }
            }
        }

        $this->attributes[$attribute_name] = json_encode($attribute_value);
        return $meta_value;
    }
}
