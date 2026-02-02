<?php

namespace App\Providers;


use Illuminate\Support\ServiceProvider;
use App\Contracts\Services\YoomoneyServiceInterface;
use App\Contracts\Services\FeedbackServiceInterface;
use App\Contracts\Services\EventServiceInterface;
use App\Contracts\Services\DamageServiceInterface;




use App\Services\YoomoneyService;
use App\Models\Feedback;
use App\Models\AppEvent;
use App\Models\Payment;
use App\Models\Damage;
use App\Models\GameSessions;



use App\Services\DamageService;



use App\Services\FeedbackService;
use App\Services\EventService;
use App\Services\SessionsGameService;

use App\Contracts\Models\FeedbackInterface;
use App\Contracts\Models\AppEventInterface;
use App\Contracts\Models\PaymentInterface;
use App\Contracts\Models\DamageInterface;
use App\Contracts\Models\GameSessionsInterface;

use App\Contracts\Services\SessionsGameServiceInterface;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {


        $this->app->bind( SessionsGameServiceInterface::class, SessionsGameService::class);
        $this->app->bind( GameSessionsInterface::class, GameSessions::class);


        $this->app->bind( PaymentInterface::class, Payment::class);

        $this->app->bind( AppEventInterface::class, AppEvent::class);
        $this->app->bind( DamageInterface::class, Damage::class);


        $this->app->bind( EventServiceInterface::class, EventService::class);
        $this->app->bind( FeedbackServiceInterface::class, FeedbackService::class);
        $this->app->bind( FeedbackInterface::class, Feedback::class);


        $this->app->bind( YoomoneyServiceInterface::class, YoomoneyService::class);
        $this->app->bind( YoomoneyServiceInterface::class, YoomoneyService::class);


        $this->app->bind(DamageServiceInterface::class, DamageService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
