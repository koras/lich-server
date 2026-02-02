<?php

namespace App\Services;

use App\Contracts\Models\FeedbackInterface;
use App\Contracts\Services\DamageServiceInterface;

class DamageService implements DamageServiceInterface
{
    public function __construct(private FeedbackInterface $feedback)
    {

    }
}
