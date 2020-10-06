<?php

namespace Baseline\Backpack\Commands;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

class CreateRequest extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bl-backpack:create_request {model}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Creates a Update/Store request for a table e.g. ';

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

        $filename = $model."Request.php";

        View::addLocation(__DIR__.'/../../../../Templates/views');
        View::addNamespace('bl-backpack',__DIR__.'/../../../../Templates/views');
        $php = view('bl-backpack::request',[
            'model' => $model,
            'tenant' => config('tenant')
        ]);

        $path = base_path('app/Http/Requests/Admin/'.$filename);
        file_put_contents($path,$php);
        print("Created request ".$filename."\n");
    }
}
