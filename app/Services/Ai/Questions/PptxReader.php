<?php

namespace App\Services\Ai\Questions;

use App\Exceptions\Ai\GenerationFailed;
use DOMDocument;
use DOMElement;
use DOMXPath;
use ZipArchive;

/**
 * Pulls the text out of a PowerPoint (.pptx) file, slide by slide in presentation order.
 * The file is a teacher's upload, so entry sizes are capped before anything is unpacked.
 */
class PptxReader
{
    private const MAX_SLIDES = 300;

    private const MAX_ENTRY_BYTES = 5 * 1024 * 1024;

    private const DRAWING = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    private const PRESENTATION = 'http://schemas.openxmlformats.org/presentationml/2006/main';

    private const RELATION = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @return string "Slide 1:" followed by that slide's lines, and so on; slides without text are left out
     *
     * @throws GenerationFailed
     */
    public function text(string $path): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new GenerationFailed('That file could not be opened. Save it as .pptx in PowerPoint and upload it again.');
        }

        try {
            $slides = $this->slideNames($zip);
            if ($slides === []) {
                throw new GenerationFailed('No slides were found in that file. Is it a PowerPoint .pptx?');
            }

            $out = [];
            foreach (array_slice($slides, 0, self::MAX_SLIDES) as $number => $name) {
                $lines = $this->lines($this->xml($zip, $name));
                if ($lines !== []) {
                    $out[] = 'Slide '.($number + 1).":\n".implode("\n", $lines);
                }
            }
        } finally {
            $zip->close();
        }

        if ($out === []) {
            throw new GenerationFailed('The slides have no readable text (they may be pictures). Type the topic instead.');
        }

        return implode("\n\n", $out);
    }

    /**
     * @return list<string>
     */
    private function slideNames(ZipArchive $zip): array
    {
        $presentation = $this->xml($zip, 'ppt/presentation.xml');
        $relations = $this->xml($zip, 'ppt/_rels/presentation.xml.rels');
        if ($presentation === null || $relations === null) {
            return [];
        }

        $targets = [];
        foreach ($relations->getElementsByTagName('Relationship') as $relation) {
            $target = $relation->getAttribute('Target');
            $targets[$relation->getAttribute('Id')] = str_starts_with($target, '/') ? ltrim($target, '/') : 'ppt/'.$target;
        }

        $names = [];
        foreach ($presentation->getElementsByTagNameNS(self::PRESENTATION, 'sldId') as $slide) {
            $name = $targets[$slide->getAttributeNS(self::RELATION, 'id')] ?? null;
            if ($name !== null) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * @return list<string> one entry per paragraph that has text
     */
    private function lines(?DOMDocument $slide): array
    {
        if ($slide === null) {
            return [];
        }
        $xpath = new DOMXPath($slide);
        $xpath->registerNamespace('a', self::DRAWING);

        $lines = [];
        /** @var DOMElement $paragraph */
        foreach ($xpath->query('//a:p') ?: [] as $paragraph) {
            $line = '';
            foreach ($xpath->query('.//a:t', $paragraph) ?: [] as $run) {
                $line .= $run->textContent;
            }
            if (trim($line) !== '') {
                $lines[] = trim($line);
            }
        }

        return $lines;
    }

    private function xml(ZipArchive $zip, string $name): ?DOMDocument
    {
        $entry = $zip->statName($name);
        if ($entry === false) {
            return null;
        }
        if ($entry['size'] > self::MAX_ENTRY_BYTES) {
            throw new GenerationFailed('That file is unusually large inside and was not read.');
        }
        $source = $zip->getFromName($name, self::MAX_ENTRY_BYTES);
        // Office files never declare a DTD; refusing one rules out entity expansion tricks.
        if ($source === false || $source === '' || stripos($source, '<!DOCTYPE') !== false) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $loaded = $document->loadXML($source, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $loaded ? $document : null;
    }
}
