{!! '<?php' !!}

namespace App\Models;

use Baseline\Backpack\Model\Traits\ProtectAttribute;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Baseline\Backpack\Model\Traits\IsTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;

class {{ $model }} extends Model
{
    use CrudTrait,
        Notifiable,
        ProtectAttribute,
        IsTenant;

    protected $table = '{{ $table }}';
    protected $primaryKey = 'id';
    public $timestamps = true;
    protected $hidden = [ "id" ];
    protected $fillable = [
    @foreach($fields ?? [] as $field)
        "{{ $field }}",
        @endforeach
    ];

    protected $noupdate = [ '{{ $tenant['foreign_key'] }}' ];

    protected static function boot()
    {
        parent::boot();
    }
}
