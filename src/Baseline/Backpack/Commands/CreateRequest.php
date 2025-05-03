<?php

namespace Baseline\Backpack\Commands;

use App\Models\Tenant;
use App\Models\User;
use Baseline\Backpack\Build\CreateTool;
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
    protected $signature = 'bl-backpack:create_request {--module=} {table} {model} {ancestors_comma_delimited} {fields_comma_delimited} {route_parent}';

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
        $fields = $this->argument("fields_comma_delimited") ? explode(",",$this->argument("fields_comma_delimited")) : [];
        $ancestors = $this->argument("ancestors_comma_delimited") ? explode(",",$this->argument("ancestors_comma_delimited")) : [];
        $table = $this->argument('table');
        $route_parent = $this->argument('route_parent');
        $module = $this->option('module');

        $filename = CreateTool::createRequest($model,$fields,$ancestors,$table,$route_parent,$module);
        print("Created request ".$filename."\n");
    }
}
