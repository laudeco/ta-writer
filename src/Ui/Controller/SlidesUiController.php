<?php

declare(strict_types=1);

namespace App\Ui\Controller;

use App\Storage\Exception\DocumentNotFoundException;
use App\Storage\TaRepositoryInterface;
use App\Ui\Slides\SlideModelBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A technical analysis as a reveal.js presentation: epics across, technical stories next, the subtasks stacked below.
 */
final class SlidesUiController extends AbstractController
{
    public function __construct(
        private readonly TaRepositoryInterface $repository,
        private readonly SlideModelBuilder $slides,
    ) {
    }

    #[Route('/documents/{id}/slides', name: 'ui_slides', methods: ['GET'])]
    public function show(string $id): Response
    {
        try {
            $stored = $this->repository->get($id);
        } catch (DocumentNotFoundException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        return $this->render('ui/slides/show.html.twig', ['id' => $id] + $this->slides->build($stored->data));
    }
}
