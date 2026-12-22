<?php

declare(strict_types=1);

use Crab\Http\Response;
use Crab\Route;

Route::get('/', static fn(): Response => Response::redirect('/admin'));
