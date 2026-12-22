<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Action\Finder;
use Crab\Deck\Action\Spot;
use Crab\Deck\File\Files;
use Crab\Deck\Refused;
use Crab\Http\HttpException;

/**
 * Takes a file for a field of a form. It waits to be saved with it.
 */
final readonly class TakeFile
{
    public function __construct(
        private Finder $finder,
        private Files $files,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Request $request): array
    {
        $person = Gate::person($request);
        $sent = $request->getParsedBody();
        $file = $request->file('file');
        $field = is_array($sent) ? $sent['field'] ?? null : null;
        if (!is_array($sent) || $file === null || !is_string($field) || $file->getError() !== UPLOAD_ERR_OK) {
            throw new Refused('A file is sent as "file", with the "field" it is for.');
        }
        $spot = Spot::of($sent);
        $form = $this->finder->form($spot, $person);
        $upload = $form->form->upload($field, $form->given);
        [$wrong, $type] = $upload->refuses($file);
        if ($wrong !== null) {
            throw new HttpException(422, "{$upload->heading($form->given)} {$wrong}.");
        }
        return $this->files->told($this->files->take($file, $type, $person, "{$spot->form()} {$field}"));
    }
}
