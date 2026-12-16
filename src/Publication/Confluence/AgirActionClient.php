<?php

declare(strict_types=1);

namespace App\Publication\Confluence;

use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Creates and updates AGIR pages through the page editor's own forms (createpage/docreatepage, editpage/doeditpage),
 * with a Personal Access Token. The classic REST API is not used: it is blocked for this instance, and the forms are
 * what the editor posts. Verified on the AGIR instance (see docs/agir-element-insertion.md).
 *
 * A write never follows its redirect: the page id is read from the Location header of the response.
 */
final class AgirActionClient
{
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly string $baseUrl,
        private readonly ?string $token,
    ) {
    }

    /**
     * The storage of a page as the editor shows it, with the fields of its edit form.
     *
     * @return array{storage: string, fields: array<string, string>}
     */
    public function editorPage(string $pageId): array
    {
        $html = $this->get(sprintf('/pages/editpage.action?pageId=%s', rawurlencode($pageId)));
        $storage = $this->textareaById($html, 'wysiwygTextarea');
        if ($storage === null) {
            throw new \RuntimeException(sprintf('AGIR page %s has no editor content: the token may not reach it.', $pageId));
        }

        return ['storage' => $storage, 'fields' => $this->formFields($html, 'editpageform')];
    }

    /**
     * The storage of a page template of the space, read from the template editor. A reference is the template id, or its
     * URL (the id is read from "entityId=").
     */
    public function storageOf(string $reference, string $spaceKey): string
    {
        return $this->templateOf($reference, $spaceKey)['storage'];
    }

    /**
     * A page template of the space, as the template editor shows it: its storage and its labels. The labels are the
     * ones a page created from the template gets in the editor's create form.
     *
     * @return array{storage: string, labels: list<string>}
     */
    public function templateOf(string $reference, string $spaceKey): array
    {
        if (preg_match('/entityId=(\d+)|^\s*(\d+)\s*$/', $reference, $m) !== 1) {
            throw new \RuntimeException(sprintf('"%s" is not a page template id or URL.', $reference));
        }
        $entityId = $m[1] !== '' ? $m[1] : $m[2];
        $html = $this->get(sprintf('/pages/templates2/editpagetemplate.action?entityId=%s&key=%s', $entityId, rawurlencode($spaceKey)));
        $storage = $this->textareaById($html, 'wysiwygTextarea');
        if ($storage === null) {
            // AGIR answers a template the token may not edit with a 200 "Not Permitted" page: say so, it is not an empty template
            if ($this->isNotPermitted($html)) {
                throw new \RuntimeException(sprintf('AGIR refused access to the page template %s (Not Permitted): the account of the token cannot open the template editor of space %s. Ask an administrator of the space for the right to edit its page templates.', $entityId, $spaceKey));
            }

            throw new \RuntimeException(sprintf('AGIR page template %s has no editor content.', $entityId));
        }

        return ['storage' => $storage, 'labels' => $this->labelsOf($html)];
    }

    /**
     * Creates a child page of $parentId in $spaceKey and returns the id of the new page. The page gets $labels, as the
     * create form of the editor does (its labelsString field).
     *
     * @param list<string> $labels
     */
    public function createChild(string $spaceKey, string $parentId, string $parentTitle, string $title, string $storage, array $labels = []): string
    {
        $html = $this->get(sprintf(
            '/pages/createpage.action?spaceKey=%s&fromPageId=%s',
            rawurlencode($spaceKey),
            rawurlencode($parentId),
        ));
        $fields = array_merge($this->formFields($html, 'createpageform'), [
            'title' => $title,
            'wysiwygContent' => $storage,
            'parentPageId' => $parentId,
            'parentPageString' => $parentTitle,
            'fromPageId' => $parentId,
            'spaceKey' => $spaceKey,
            'newSpaceKey' => $spaceKey,
            'titleWritten' => 'true',
        ], $labels !== [] ? ['labelsString' => implode(' ', $labels)] : []);

        $location = $this->post('/pages/docreatepage.action', $fields);
        $pageId = $this->pageIdFrom($location);
        if ($pageId === null) {
            throw new \RuntimeException(sprintf('AGIR did not create "%s" under %s (Location: %s).', $title, $parentId, $location));
        }

        return $pageId;
    }

    /**
     * Replaces the storage of a page with a new version. The $labels are added to the labels the page already has (the
     * labelsString field of the edit form), never replacing them.
     *
     * @param list<string> $labels
     *
     * @return bool false when labels were asked and the edit form has no labelsString field: the page is written, but
     *              its labels are left alone (writing the field blindly could replace the labels of the page)
     */
    public function update(string $pageId, string $storage, ?string $comment = null, array $labels = []): bool
    {
        $editor = $this->editorPage($pageId);
        $fields = array_merge($editor['fields'], ['wysiwygContent' => $storage]);
        $labelsApplied = true;
        if ($labels !== []) {
            if (array_key_exists('labelsString', $fields)) {
                $present = array_filter(preg_split('/\s+/', trim($fields['labelsString'])) ?: [], static fn (string $label): bool => $label !== '');
                $fields['labelsString'] = implode(' ', array_values(array_unique(array_merge($present, $labels))));
            } else {
                $labelsApplied = false;
            }
        }
        if ($comment !== null && array_key_exists('versionComment', $fields)) {
            $fields['versionComment'] = $comment;
        }

        $location = $this->post(sprintf('/pages/doeditpage.action?pageId=%s', rawurlencode($pageId)), $fields);
        if ($this->pageIdFrom($location) !== $pageId) {
            throw new \RuntimeException(sprintf('AGIR did not update page %s (Location: %s).', $pageId, $location));
        }

        return $labelsApplied;
    }

    /**
     * Adds the labels the page does not have yet, the way the editor's label dialog does: the UI REST endpoint of the
     * editor (/rest/ui/1.0/content/{id}/labels), which is not the blocked classic API. The forms of a page carry no
     * label field on an existing page, and nothing proves the create form applies its own, so this is the way the
     * labels of the template reach every page, created or updated. Labels already on the page are left alone.
     *
     * @param list<string> $labels
     *
     * @return list<string> the labels that could not be added (empty when all are on the page)
     */
    public function addLabels(string $pageId, array $labels): array
    {
        $labels = array_values(array_unique(array_filter(array_map('trim', $labels), static fn (string $label): bool => $label !== '')));
        if ($labels === []) {
            return [];
        }
        $path = sprintf('/rest/ui/1.0/content/%s/labels', rawurlencode($pageId));
        $headers = ['Authorization' => 'Bearer '.(string) $this->token, 'X-Atlassian-Token' => 'no-check', 'Accept' => 'application/json'];

        $present = [];
        $list = $this->http->request('GET', $this->url($path), ['headers' => $headers]);
        if ($list->getStatusCode() === 200) {
            $data = json_decode($list->getContent(false), true);
            foreach (is_array($data) ? ($data['labels'] ?? []) : [] as $label) {
                $present[] = (string) ($label['name'] ?? '');
            }
        }
        $missing = array_values(array_diff($labels, $present));
        $failed = [];
        foreach ($missing as $index => $name) {
            $response = $this->http->request('POST', $this->url($path), [
                'headers' => $headers + ['Content-Type' => 'application/json'],
                'body' => json_encode([['name' => $name, 'prefix' => 'global', 'id' => $index + 1]], JSON_THROW_ON_ERROR),
            ]);
            if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
                $failed[] = $name;
            }
        }

        return $failed;
    }

    public function configured(): bool
    {
        return (string) $this->token !== '';
    }

    /**
     * The page of this title that sits directly under $parentId in $spaceKey, or null.
     */
    public function findChild(string $spaceKey, string $parentId, string $title): ?string
    {
        foreach ($this->titledPages($spaceKey, $title) as $page) {
            if ($page['parent'] === $parentId) {
                return $page['id'];
            }
        }

        return null;
    }

    /**
     * Every page of this title in the space, with its parent. Found by a title search, then checked page by page.
     *
     * @return list<array{id: string, parent: string}>
     */
    public function titledPages(string $spaceKey, string $title): array
    {
        $html = $this->get(sprintf(
            '/dosearchsite.action?queryString=%s&where=%s',
            rawurlencode('"'.$title.'"'),
            rawurlencode($spaceKey),
        ));
        preg_match_all('#/spaces/[^/"]+/pages/(\d+)/#', $html, $matches);
        $pages = [];
        foreach (array_slice(array_values(array_unique($matches[1])), 0, 30) as $candidate) {
            // the search index can still list a page that is gone: it is not a page to match
            $page = $this->viewOrNull($candidate);
            if ($page === null) {
                continue;
            }
            $found = $this->metaContent($page, 'ajs-page-title');
            if ($found !== null && self::sameTitle($found, $title)) {
                $pages[] = ['id' => $candidate, 'parent' => $this->metaContent($page, 'ajs-parent-page-id') ?? ''];
            }
        }

        return $pages;
    }

    /** The page's view, or null when AGIR has no such page (404). */
    private function viewOrNull(string $pageId): ?string
    {
        try {
            return $this->get(sprintf('/pages/viewpage.action?pageId=%s', rawurlencode($pageId)));
        } catch (\RuntimeException $e) {
            if (str_contains($e->getMessage(), 'HTTP 404')) {
                return null;
            }

            throw $e;
        }
    }

    private function metaContent(string $html, string $name): ?string
    {
        $xpath = new \DOMXPath($this->dom($html));
        $meta = $xpath->query(sprintf('//meta[@name="%s"]', $name));
        $node = $meta !== false ? $meta->item(0) : null;

        return $node instanceof \DOMElement ? $node->getAttribute('content') : null;
    }

    /**
     * Titles that differ only by case, spacing around "#", or code marks are the same page for AGIR's convention.
     */
    private static function sameTitle(string $found, string $wanted): bool
    {
        $normal = static fn (string $t): string => trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/\s*#\s*/', '#', str_replace('`', '', mb_strtolower($t)))));

        return $normal($found) === $normal($wanted);
    }

    /**
     * Attaches a file (a diagram image) to a page, through the page's attachment form. The file must then be listed in
     * the page's attachments, or the attachment failed.
     */
    public function attach(string $pageId, string $filename, string $bytes, string $mime = 'image/png'): void
    {
        $form = new FormDataPart(['file_0' => new DataPart($bytes, $filename, $mime), 'comment' => '']);
        $response = $this->http->request('POST', $this->url(sprintf('/pages/doattachfile.action?pageId=%s', rawurlencode($pageId))), [
            'headers' => array_merge($this->headers(), $form->getPreparedHeaders()->toArray()),
            'body' => $form->bodyToIterable(),
            'max_redirects' => 0,
        ]);
        $status = $response->getStatusCode();
        if ($status === 401 || $status === 403) {
            throw new \RuntimeException(sprintf('AGIR rejected the token on the attachment of %s (HTTP %d).', $pageId, $status));
        }
        // AGIR answers the upload with a redirect (or the attachments page): the file is checked in the page's attachments
        $response->getContent(false);
        $listed = $this->get(sprintf('/pages/viewpageattachments.action?pageId=%s', rawurlencode($pageId)));
        if (!str_contains($listed, $filename)) {
            throw new \RuntimeException(sprintf('AGIR did not attach %s to page %s (HTTP %d).', $filename, $pageId, $status));
        }
    }

    /**
     * The id of the parent page of a page, as the page itself declares it ("" for a page at the top of the space).
     */
    public function parentId(string $pageId): string
    {
        $html = $this->get(sprintf('/pages/viewpage.action?pageId=%s', rawurlencode($pageId)));
        $xpath = new \DOMXPath($this->dom($html));
        $meta = $xpath->query('//meta[@name="ajs-parent-page-id"]');
        $node = $meta !== false ? $meta->item(0) : null;

        return $node instanceof \DOMElement ? $node->getAttribute('content') : '';
    }

    /**
     * The title of a page, as the page itself declares it.
     */
    public function pageTitle(string $pageId): string
    {
        $html = $this->get(sprintf('/pages/viewpage.action?pageId=%s', rawurlencode($pageId)));
        $xpath = new \DOMXPath($this->dom($html));
        $meta = $xpath->query('//meta[@name="ajs-page-title"]');
        $title = $meta !== false && $meta->length > 0 ? $meta->item(0) : null;
        if (!$title instanceof \DOMElement || $title->getAttribute('content') === '') {
            throw new \RuntimeException(sprintf('AGIR page %s does not declare its title.', $pageId));
        }

        return $title->getAttribute('content');
    }

    private function get(string $path): string
    {
        $response = $this->http->request('GET', $this->url($path), [
            'headers' => $this->headers(),
            'max_redirects' => 5,
        ]);
        $status = $response->getStatusCode();
        if ($status === 401 || $status === 403) {
            throw new \RuntimeException(sprintf('AGIR rejected the token on GET %s (HTTP %d).', $path, $status));
        }
        if ($status !== 200) {
            throw new \RuntimeException(sprintf('AGIR GET %s returned HTTP %d.', $path, $status));
        }
        $html = $response->getContent(false);
        if (str_contains($response->getInfo('url') ?? '', 'login.action')) {
            throw new \RuntimeException(sprintf('AGIR redirected GET %s to login: the token has no access to it.', $path));
        }

        return $html;
    }

    /**
     * @param array<string, string> $fields
     *
     * @return string the Location header of the response, empty when there is none
     */
    private function post(string $path, array $fields): string
    {
        $response = $this->http->request('POST', $this->url($path), [
            'headers' => $this->headers(),
            'body' => $fields,
            'max_redirects' => 0,
        ]);
        $status = $response->getStatusCode();
        if ($status === 401 || $status === 403) {
            throw new \RuntimeException(sprintf('AGIR rejected the token on POST %s (HTTP %d).', $path, $status));
        }
        if ($status !== 302 && $status !== 303 && $status !== 200) {
            throw new \RuntimeException(sprintf('AGIR POST %s returned HTTP %d.', $path, $status));
        }

        $location = $response->getHeaders(false)['location'][0] ?? '';
        if ($location === '') {
            // a refused form comes back as a page of the editor, with the reason in its message
            throw new \RuntimeException(sprintf('AGIR refused POST %s: %s', $path, $this->visibleError($response->getContent(false))));
        }

        return $location;
    }

    /**
     * The message Confluence shows on a refused form (an error or warning box), or a generic line when there is none.
     */
    private function visibleError(string $html): string
    {
        $xpath = new \DOMXPath($this->dom($html));
        $nodes = $xpath->query('//*[contains(@class,"aui-message") or contains(@class,"error") or contains(@class,"field-error")]');
        if ($nodes !== false) {
            foreach ($nodes as $node) {
                $text = trim((string) preg_replace('/\s+/', ' ', $node->textContent));
                if ($text !== '') {
                    return mb_substr($text, 0, 300);
                }
            }
        }

        return 'no reason shown by AGIR';
    }

    /**
     * @return array<string, string>
     */
    private function formFields(string $html, string $formId): array
    {
        $dom = $this->dom($html);
        $form = $dom->getElementById($formId);
        if ($form === null) {
            $xpath = new \DOMXPath($dom);
            $found = $xpath->query(sprintf('//form[@id="%s"]', $formId));
            $form = $found !== false && $found->length > 0 ? $found->item(0) : null;
        }
        if (!$form instanceof \DOMElement) {
            throw new \RuntimeException(sprintf('AGIR form "%s" not found: the page is not the editor.', $formId));
        }

        $fields = [];
        foreach ($form->getElementsByTagName('input') as $input) {
            $name = $input->getAttribute('name');
            $type = strtolower($input->getAttribute('type') ?: 'text');
            if ($name === '' || in_array($type, ['checkbox', 'radio', 'submit', 'button', 'image', 'file'], true)) {
                continue;
            }
            $fields[$name] = $input->getAttribute('value');
        }
        foreach ($form->getElementsByTagName('textarea') as $textarea) {
            $name = $textarea->getAttribute('name');
            if ($name !== '') {
                $fields[$name] = $textarea->textContent;
            }
        }

        return $fields;
    }

    /**
     * The labels of an editor page (a template): the space-separated value of its labelsString field.
     *
     * @return list<string>
     */
    private function labelsOf(string $html): array
    {
        $xpath = new \DOMXPath($this->dom($html));
        $field = $xpath->query('//input[@name="labelsString"]');
        $node = $field !== false ? $field->item(0) : null;
        $value = $node instanceof \DOMElement ? $node->getAttribute('value') : '';

        return array_values(array_filter(preg_split('/\s+/', trim($value)) ?: [], static fn (string $label): bool => $label !== ''));
    }

    private function textareaById(string $html, string $id): ?string
    {
        $textarea = $this->dom($html)->getElementById($id);

        return $textarea instanceof \DOMElement ? $textarea->textContent : null;
    }

    private function isNotPermitted(string $html): bool
    {
        $titles = $this->dom($html)->getElementsByTagName('title');

        return $titles->length > 0 && stripos((string) $titles->item(0)?->textContent, 'Not Permitted') !== false;
    }

    private function dom(string $html): \DOMDocument
    {
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $dom;
    }

    private function pageIdFrom(string $location): ?string
    {
        if (preg_match('#/pages/(\d+)(?:/|$|\?)#', $location, $m) === 1) {
            return $m[1];
        }
        if (preg_match('#pageId=(\d+)#', $location, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'Authorization' => 'Bearer '.(string) $this->token,
            'X-Atlassian-Token' => 'no-check',
            'Accept' => 'text/html,application/xhtml+xml',
        ];
    }

    private function url(string $path): string
    {
        return rtrim($this->baseUrl, '/').$path;
    }
}
