<?php

namespace Baseline\Backpack\Commands;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

class CreateController extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bl-backpack:create_controller {model} {basename} {name_singular} {name_plural} {operation_list_comma_seperated} {parent} {baseroute}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Creates a controller for a model e.g. ';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $model = $this->argument("model");
        $basename = strtolower($this->argument("basename"));
        $name_singular = strtolower($this->argument("name_singular"));
        $name_plural = strtolower($this->argument("name_plural"));
        $operations = explode(",",$this->argument("operation_list_comma_seperated"));
        $parent = strtolower($this->argument("parent"));
        $baseroute = strtolower($this->argument("baseroute"));

        $filename = $model."Controller.php";

        View::addLocation(__DIR__.'/../../../../Templates/views');
        View::addNamespace('bl-backpack',__DIR__.'/../../../../Templates/views');
        $php = view('bl-backpack::controller',[
            'model' => $model,
            'basename' => $basename,
            'name_singular' => $name_singular,
            'name_plural' => $name_plural,
            'operations' => $operations,
            'parent' => $parent,
            'baseroute' => $baseroute,
            'tenant' => config('tenant')
        ]);

        $path = base_path('app/Http/Controllers/Admin/'.$filename);
        file_put_contents($path,$php);
        print("Created controller ".$filename."\n");
        print("NB!!!! run composer dump-autoload\n");

    }
}
