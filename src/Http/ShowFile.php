<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Contracts\Storage\FileNotFound;
use Crab\Deck\Action\Finder;
use Crab\Deck\Action\Spot;
use Crab\Deck\File\Files;
use Crab\Deck\File\Kinds;
use Crab\Deck\Input\Upload;
use Crab\Http\HttpException;
use Crab\Http\Response;
use Psr\Http\Message\StreamInterface;

/**
 * A file of a form, for whoever has the form: one they sent that waits, or one the row has. Only pictures are shown as
 * what they are, and nothing in one can run.
 */
final readonly class ShowFile
{
    public function __construct(
        private Finder $finder,
        private Files $files,
    ) {}

    public function handle(Request $request): Response
    {
        $sent = $request->getQueryParams();
        $id = $sent['id'] ?? null;
        $stream = is_string($id) ? $this->stream($request, $sent, $id) : null;
        if ($stream === null) {
            throw new HttpException(404, 'There is no such file.');
        }
        $type = Kinds::of($stream);
        return new Response(
            200,
            [
                'Content-Type' => Kinds::isPicture($type) ? $type : 'application/octet-stream',
                'Content-Disposition' => Kinds::isPicture($type) ? 'inline' : 'attachment',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
            ],
            $stream,
        );
    }

    /**
     * @param array<array-key, mixed> $sent
     */
    private function stream(Request $request, array $sent, string $id): ?StreamInterface
    {
        $person = Gate::person($request);
        try {
            if (!isset($sent['field'])) {
                return $this->files->find($id, $person)?->stream();
            }
            $form = $this->finder->form(Spot::of($sent), $person);
            $upload = $form->form->upload(is_string($sent['field']) ? $sent['field'] : '', $form->given);
            $path = $form->row === null || $upload->isStored() ? null : $upload->pathOf($form->row, $form->given);
            return $path === null || $id !== Upload::idOf($path) ? null : $upload->diskOf($this->files)->read($path);
        } catch (FileNotFound) {
            return null;
        }
    }
}
