<?php

declare(strict_types=1);

namespace App\Ui\Controller;

use App\Component\Component;
use App\Component\ComponentRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The list of components: add, change and remove. A subtask keeps the name of the component it chose, so removing a
 * component changes no analysis (the name is then shown as it is).
 */
final class ComponentUiController extends AbstractController
{
    public function __construct(private readonly ComponentRepository $components)
    {
    }

    #[Route('/components', name: 'ui_components', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('ui/components/index.html.twig', ['components' => $this->components->all()]);
    }

    #[Route('/components', name: 'ui_component_add', methods: ['POST'])]
    public function add(Request $request): Response
    {
        return $this->write(fn () => $this->components->add($this->fromRequest($request)), 'Component added.');
    }

    #[Route('/components/save', name: 'ui_component_save', methods: ['POST'])]
    public function save(Request $request): Response
    {
        $original = (string) $request->request->get('original', '');

        return $this->write(fn () => $this->components->update($original, $this->fromRequest($request)), 'Component saved. A subtask that named the old name keeps it: change it in the analysis if the name changed.');
    }

    #[Route('/components/delete', name: 'ui_component_delete', methods: ['POST'])]
    public function delete(Request $request): Response
    {
        $name = (string) $request->request->get('name', '');
        if (!$this->components->remove($name)) {
            $this->addFlash('error', sprintf('No component named %s.', $name));

            return $this->redirectToRoute('ui_components');
        }
        $this->addFlash('success', 'Component removed. The subtasks that named it keep the name.');

        return $this->redirectToRoute('ui_components');
    }

    private function fromRequest(Request $request): Component
    {
        return new Component(
            trim((string) $request->request->get('name', '')),
            trim((string) $request->request->get('confluencePage', '')),
            trim((string) $request->request->get('jiraComponent', '')),
            trim((string) $request->request->get('label', '')),
        );
    }

    private function write(callable $action, string $done): Response
    {
        try {
            $action();
            $this->addFlash('success', $done);
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('ui_components');
    }
}
