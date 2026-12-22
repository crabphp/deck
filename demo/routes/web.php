<?php

declare(strict_types=1);

use Crab\Http\Response;
use Crab\Route;
use Demo\Files;

Route::get('/', static fn(): Response => Response::redirect('/admin'));
Route::get('/files/{path:.+}', [Files::class, 'show']);
Route::get('/games/{id}/download', [Files::class, 'game']);
