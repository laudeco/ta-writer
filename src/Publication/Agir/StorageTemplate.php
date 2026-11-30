<?php

declare(strict_types=1);

namespace App\Publication\Agir;

/**
 * Fills the value cells of a template's details table by their label (<th>), keeping the rest of the page.
 *
 * The page body comes from the editor, which is HTML and not always well-formed XML (void tags such as <img> and <br>
 * are not closed): it is read with the HTML parser, and written back as well-formed XML. Pure work on the string:
 * no client, no network.
 */
final class StorageTemplate
{
    private const ROOT_ID = 'ta-writer-root';
    private const NS_MARK = '-ns-';

    /** Rows that Confluence fills itself (child list, attachments): they are kept whatever the content. */
    private const KEPT_ROWS = ['Sub-Tasks', 'Attachments'];

    /**
     * Every other value row of the template is cleared to "-" (unless it is kept): a template holds values of its own
     * (another analyst, another ticket), and they must not stay on the page.
     *
     * @param array<string, string> $cells    label => XHTML of the cell
     * @param list<string>          $optional labels added as a new row when the reference page does not have them
     *
     * @throws \RuntimeException when a required label is missing
     */
    public function apply(string $storage, array $cells, array $optional = []): string
    {
        $dom = $this->parse($storage);
        $root = $this->root($dom);

        $rows = [];
        foreach ($dom->getElementsByTagName('tr') as $row) {
            $th = $this->firstChild($row, 'th');
            if ($th !== null) {
                $rows[trim($th->textContent)] = $row;
            }
        }

        foreach ($rows as $label => $row) {
            if (isset($cells[$label]) || \in_array($label, self::KEPT_ROWS, true)) {
                continue;
            }
            $td = $this->firstChild($row, 'td');
            if ($td !== null) {
                $this->replaceContent($dom, $td, '-');
            }
        }

        foreach ($cells as $label => $value) {
            if (!isset($rows[$label])) {
                if (!\in_array($label, $optional, true)) {
                    throw new \RuntimeException(sprintf('Label "%s" not found in the reference page.', $label));
                }
                $this->appendRow($dom, $label, $value);
                continue;
            }
            $td = $this->firstChild($rows[$label], 'td');
            if ($td === null) {
                throw new \RuntimeException(sprintf('Label "%s" has no value cell in the reference page.', $label));
            }
            $this->replaceContent($dom, $td, $value);
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveXML($child);
        }

        return (string) preg_replace('/<(\/?)(ac|ri)'.self::NS_MARK.'/', '<$1$2:', $out);
    }

    /**
     * The storage as a DOM, under a root element of our own.
     */
    private function parse(string $html): \DOMDocument
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        // the HTML parser drops namespace prefixes of elements: ac:/ri: tags are protected for the parse
        $protected = (string) preg_replace('/<(\/?)(ac|ri):/', '<$1$2'.self::NS_MARK, $html);
        $dom->loadHTML(
            '<?xml encoding="UTF-8"?><div id="'.self::ROOT_ID.'">'.$protected.'</div>',
            LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $dom;
    }

    private function root(\DOMDocument $dom): \DOMElement
    {
        $found = (new \DOMXPath($dom))->query(sprintf('//div[@id="%s"]', self::ROOT_ID));
        $root = $found === false ? null : $found->item(0);
        if (!$root instanceof \DOMElement) {
            throw new \RuntimeException('The reference page storage could not be read.');
        }

        return $root;
    }

    private function firstChild(\DOMNode $node, string $name): ?\DOMElement
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement && strtolower($child->nodeName) === $name) {
                return $child;
            }
        }

        return null;
    }

    private function replaceContent(\DOMDocument $dom, \DOMElement $cell, string $xhtml): void
    {
        while ($cell->firstChild !== null) {
            $cell->removeChild($cell->firstChild);
        }
        foreach ($this->fragment($dom, $xhtml)->childNodes as $child) {
            $cell->appendChild($dom->importNode($child, true));
        }
    }

    private function appendRow(\DOMDocument $dom, string $label, string $value): void
    {
        $table = $dom->getElementsByTagName('table')->item(0);
        if ($table === null) {
            throw new \RuntimeException('The reference page has no details table.');
        }
        $tbody = $table->getElementsByTagName('tbody')->item(0) ?? $table;
        $row = $dom->createElement('tr');
        $th = $dom->createElement('th');
        $th->appendChild($dom->createTextNode($label));
        $td = $dom->createElement('td');
        $row->appendChild($th);
        $row->appendChild($td);
        $tbody->appendChild($row);
        $this->replaceContent($dom, $td, $value);
    }

    /**
     * The XHTML of a value, as the children of a root element of the page's own document.
     */
    private function fragment(\DOMDocument $dom, string $xhtml): \DOMElement
    {
        $wrapper = $this->parse($xhtml);

        return $this->root($wrapper);
    }
}
