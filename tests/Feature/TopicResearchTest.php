<?php

use App\Ai\Agents\AdminAssistantAgent;
use App\Ai\Tools\GenerateExamQuestionsTool;
use App\Ai\Tools\ResearchTopicTool;
use App\Models\Exam;
use App\Models\PendingAiAction;
use App\Models\User;
use App\Services\TopicResearchService;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Tools\Request;

it('fetches topic summary through TopicResearchService', function () {
    Http::fake([
        'https://en.wikipedia.org/api/rest_v1/page/summary/*' => Http::response([
            'title' => 'Photosynthesis',
            'description' => 'Biological process using light',
            'extract' => 'Photosynthesis is a system of biological processes by which organisms convert light into chemical energy.',
        ], 200),
        '*' => Http::response('', 404),
    ]);

    $service = new TopicResearchService;
    $result = $service->research('Photosynthesis');

    expect($result)->toContain('Topic: Photosynthesis')
        ->and($result)->toContain('Overview: Biological process using light')
        ->and($result)->toContain('convert light into chemical energy');
});

it('handles network failure gracefully in TopicResearchService', function () {
    Http::fake([
        '*' => Http::response('Service unavailable', 500),
    ]);

    $service = new TopicResearchService;
    $result = $service->research('Nonexistent Topic');

    expect($result)->toBeNull();
});

it('restricts ResearchTopicTool to administrators', function () {
    $student = User::factory()->create();
    $this->actingAs($student);

    $tool = new ResearchTopicTool;
    $result = $tool->handle(new Request(['topic' => 'Python']));

    expect($result)->toContain('Only admins');
});

it('requires a topic in ResearchTopicTool', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $tool = new ResearchTopicTool;
    $result = $tool->handle(new Request(['topic' => '   ']));

    expect($result)->toContain('Error: a topic is required');
});

it('returns numbered citable sources in ResearchTopicTool', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Http::fake([
        'https://en.wikipedia.org/api/rest_v1/page/summary/*' => Http::response([
            'title' => 'Cellular Respiration',
            'description' => 'Metabolic pathway',
            'extract' => 'Cellular respiration is a series of chemical reactions that break down glucose to produce ATP, which can be used as energy to power many reactions throughout the body.',
        ], 200),
        '*' => Http::response('', 404),
    ]);

    $tool = new ResearchTopicTool;
    $result = (string) $tool->handle(new Request(['topic' => 'Cellular Respiration']));

    expect($result)->toContain('Web research for "Cellular Respiration"')
        ->and($result)->toContain('https://en.wikipedia.org/wiki/Cellular_Respiration')
        ->and($result)->toContain('[1] Wikipedia - Cellular Respiration')
        ->and($result)->toContain('Cite facts inline as [1]')
        ->and($result)->toContain('"Sources" list')
        ->and($result)->toContain('generate_exam_questions');
});

it('does not fabricate citations when research returns no sources', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Http::fake([
        '*' => Http::response('', 500),
    ]);

    $tool = new ResearchTopicTool;
    $result = (string) $tool->handle(new Request(['topic' => 'Unknown Topic']));

    expect($result)->toContain('found no sources')
        ->and($result)->toContain('do not invent citations')
        ->and($result)->not->toContain('https://');
});

it('auto-researches topic when source_text is empty in GenerateExamQuestionsTool', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $exam = Exam::factory()->create(['title' => 'Biology Exam']);

    Http::fake([
        'https://en.wikipedia.org/api/rest_v1/page/summary/*' => Http::response([
            'title' => 'Mitosis',
            'description' => 'Cell division',
            'extract' => 'Mitosis is a part of the cell cycle in which replicated chromosomes are separated into two new nuclei. Cell division gives rise to genetically identical cells.',
        ], 200),
        '*' => Http::response('', 404),
    ]);

    $tool = new GenerateExamQuestionsTool;
    $result = $tool->handle(new Request([
        'exam_id' => $exam->id,
        'source_text' => '',
        'topic' => 'Mitosis',
        'multiple_choice' => 5,
    ]));

    $action = PendingAiAction::query()->latest('id')->firstOrFail();

    expect($result)->toContain('PENDING HUMAN APPROVAL')
        ->and($action->payload['source_text'])->toContain('https://en.wikipedia.org/wiki/Mitosis')
        ->and($action->payload['sources'])->toHaveCount(1)
        ->and($action->payload['sources'][0]['url'])->toBe('https://en.wikipedia.org/wiki/Mitosis')
        ->and(collect($action->preview['changes'])->pluck('field')->all())->toContain('References (live research)');
});

it('registers research and page-reading tools in AdminAssistantAgent', function () {
    $agent = new AdminAssistantAgent;
    $tools = collect($agent->tools())->map(fn ($t) => $t->name())->all();
    $instructions = (string) $agent->instructions();

    expect($tools)->toContain('research_topic')
        ->and($tools)->toContain('read_url')
        ->and($instructions)->toContain('research_topic')
        ->and($instructions)->toContain('read_url')
        ->and($instructions)->toContain('WEB RESEARCH & CITATIONS');
});
