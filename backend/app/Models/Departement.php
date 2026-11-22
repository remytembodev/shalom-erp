<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Illuminate\Database\Eloquent\Model;

/** Service interne de l'entreprise (Commercial, Technique, Finances…), avec son chef de service. */
class Departement extends Model
{
    use JournaliseModifications;

    protected $guarded = [];

    protected $casts = ['actif' => 'boolean'];

    // --- Relations ---
    public function responsable()
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    public function membres()
    {
        return $this->hasMany(User::class);
    }

    /** Le chef de service compte parmi les personnes à qui l'on peut confier un courrier du service. */
    public function comprend(?int $userId): bool
    {
        return $userId !== null && ($this->responsable_id === $userId || $this->membres()->whereKey($userId)->exists());
    }
}
