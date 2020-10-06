<?php

namespace Baseline\Backpack\Commands;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Console\Command;

class SetupTenantInDatabase extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bl-backpack:setup_tenant_in_database';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Setup the tenant table in the database';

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
        if(!Schema::hasTable(config('tenant.relation'))) {
            Schema::create(config('tenant.relation'), function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('name');
                $table->string('basename')->unique();
                $table->boolean('enabled')->default(true);
                $table->timestamps();
            });
        }

        Schema::table('users', function (Blueprint $table) {
            if(!Schema::hasColumn('users',config('tenant.foreign_key'))) {
                $table->bigInteger(config('tenant.foreign_key'))->after('id');
            }
            if(!Schema::hasColumn('users','enabled')) {
                $table->boolean('enabled')->default(true);
            }
        });

    }
}
