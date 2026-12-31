<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Action\Finder;
use Crab\Deck\Action\Spot;
use Crab\Deck\File\Files;
use Crab\Deck\Form\OpenForm;

/**
 * The form of a row that is there, with what it holds.
 */
final readonly class ShowEdit
{
    public function __construct(
        private Finder $finder,
        private Files $files,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(string $resource, string $key, Request $request): array
    {
        $person = Gate::person($request);
        $form = $this->finder->form(new Spot($resource, $key), $person);
        $title = $form->row === null ? '' : $form->listed?->titleOf($form->row, $form->given);
        $described = $this->finder->resource($resource, $person);
        // Read once more, with what stands around its title, which the form itself has no use for.
        $row = $this->finder->row($described, $key, $form->given);
        return [
            'title' => "Edit {$title}",
            'head' => $described->head($row, $this->finder->given($person)),
            ...$this->opened($form, 'Save changes'),
            'actions' => [],
        ];
    }

    /**
     * A form as it is sent when it is opened: its blocks, and what it starts with.
     *
     * @internal
     * @param array<string, mixed> $fill
     * @return array{blocks: list<array<string, mixed>>, form: array<string, mixed>}
     */
    public function opened(OpenForm $form, string $button, array $fill = []): array
    {
        $place = $form->spot->toArray();
        $open = $form->form->open($form->given, $this->files, $place, $form->row, $fill);
        $blocks = $open['blocks'];
        unset($open['blocks']);
        return ['blocks' => $blocks, 'form' => [...$place, 'button' => $button, ...$open]];
    }
}
