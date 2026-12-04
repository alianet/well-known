<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

interface Renderer
{
    public function render(Document $document): RenderedDocument;
}
