<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Action\Finder;
use Crab\Deck\Action\Once;
use Crab\Deck\Action\Spot;
use Crab\Deck\File\Files;
use Crab\Deck\Form\Saver;
use Crab\Deck\Tell;

/**
 * Makes a row of what its form holds.
 */
final readonly class SaveNew
{
    public function __construct(
        private Finder $finder,
        private Files $files,
        private Saver $saver,
        private Once $once,
        private Tell $tell,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(string $resource, Request $request): array
    {
        $person = Gate::person($request);
        $sent = Body::of($request, ['values', 'changed', 'once']);
        $values = Body::values($sent);
        return $this->once->do(
            $person,
            $sent['once'] ?? null,
            [$resource, $values],
            function () use ($resource, $person, $values): array {
                $form = $this->finder->form(new Spot($resource), $person);
                $filled = $form->form->check($form->given, $this->files, $form->spot->form(), $values);
                $row = $this->saver->save($form->listed, $form->form, $filled, $form->given);
                $this->tell->changed($form->given, 'create', $form->listed, $row, $filled->told);
                return ['message' => "{$form->listed->one} created", 'to' => $form->listed->to($row)];
            },
            fn(): bool => $this->finder->hides(new Spot($resource), $person, []) === [],
        );
    }
}
