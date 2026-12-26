<?php

namespace App\Http\Controllers;

use App\Support\BlogCatalog;
use Inertia\Inertia;
use Inertia\Response;

class BlogController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Blog/Index', [
            'articles' => BlogCatalog::summaries(),
            'categories' => BlogCatalog::categories(),
        ]);
    }

    public function pillar(): Response
    {
        return Inertia::render('Blog/AssessmentToNextLesson');
    }

    public function show(string $slug): Response
    {
        $article = BlogCatalog::find($slug);

        abort_if($article === null || ($article['isPillar'] ?? false), 404);

        return Inertia::render('Blog/Show', [
            'article' => $article,
            'related' => BlogCatalog::related($slug),
        ]);
    }
}
