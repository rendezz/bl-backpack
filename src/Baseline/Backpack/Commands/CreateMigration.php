<?php

namespace Baseline\Backpack\Commands;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

class CreateMigration extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bl-backpack:create_migration {table}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Creates a migration (table create) for a table';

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
        $table = $this->argument("table");
        $date = Carbon::now()->format("Y_m_d");
        $filename = $date."_000000_create_".$table."_table.php";
        View::addLocation(__DIR__.'/../../../../Templates/views');
        View::addNamespace('bl-backpack',__DIR__.'/../../../../Templates/views');
        $php = view('bl-backpack::migration',[
            'class' => 'Create'.implode('',array_map(function($a) { return Str::ucfirst($a); }, explode('_',$table))).'Table',
            'table' => $table,
            'tenant' => config('tenant')
        ]);
        $path = base_path('database/migrations/'.$filename);
        file_put_contents($path,$php);
        print("Created migration ".$filename."\n");

    }
}
