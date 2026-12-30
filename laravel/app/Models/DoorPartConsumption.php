<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How much of a product a job's finished doors have taken out of stock (see DoorPartConsumer). */
class DoorPartConsumption extends Model
{
    protected $fillable = ['reservation_id', 'product_id', 'quantity'];

    protected $casts = ['quantity' => 'decimal:1'];
}
