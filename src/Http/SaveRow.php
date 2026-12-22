<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Action\Finder;
use Crab\Deck\Action\Once;
use Crab\Deck\Action\Spot;
use Crab\Deck\File\Files;
use Crab\Deck\Form\Saver;
use Crab\Deck\Refused;
use Crab\Deck\Tell;

/**
 * Changes a row: writes the fields that are not as its form opened, and no other.
 */
final readonly class SaveRow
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
    public function handle(string $resource, string $key, Request $request): array
    {
        $person = Gate::person($request);
        $sent = Body::of($request, ['values', 'changed', 'opened', 'once']);
        $values = Body::values($sent);
        $changed = Body::names($sent, 'changed');
        $opened = $sent['opened'] ?? [];
        if (!is_array($opened)) {
            throw new Refused('"opened" takes what each repeater held.');
        }
        return $this->once->do(
            $person,
            $sent['once'] ?? null,
            [$resource, $key, $values, $changed, $opened],
            function () use ($resource, $key, $person, $values, $changed, $opened): array {
                $form = $this->finder->form(new Spot($resource, $key), $person);
                $filled = $form->form->check(
                    $form->given,
                    $this->files,
                    $form->spot->form(),
                    $values,
                    $changed,
                    $form->row,
                    $opened,
                );
                $row = $this->saver->save($form->listed, $form->form, $filled, $form->given, $form->row);
                if ($filled->values !== [] || $filled->later !== []) {
                    $this->tell->changed($form->given, 'edit', $form->listed, $row, $filled->told);
                }
                return ['message' => "{$form->listed->one} saved", 'to' => $form->listed->to($row)];
            },
        );
    }
}
