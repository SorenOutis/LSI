<?php

namespace Database\Factories;

use App\Enums\QuestionType;
use App\Models\Exam;
use App\Models\ExamPart;
use App\Models\ExamSet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExamPart>
 *
 * Generates realistic `questions` JSON so grading tests exercise the real
 * shape that ExamController::submitPart() reads:
 *
 *   multiple_choice / true_false -> options[] with exactly one is_correct
 *   identification               -> correct_answer string plus accepted alternatives
 *   enumeration / matching       -> structured scored answer items
 *   essay                       -> graded by AIService, no key
 */
class ExamPartFactory extends Factory
{
    protected $model = ExamPart::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'exam_id' => Exam::factory(),
            'title' => fake()->sentence(2),
            'instructions' => fake()->sentence(),
            'type' => 'multiple_choice',
            'sort_order' => 0,
            'points' => 1,
            'options' => null,
            'questions' => [],
        ];
    }

    public function forExam(Exam $exam): static
    {
        return $this->state(fn (array $attributes) => ['exam_id' => $exam->id]);
    }

    /**
     * Attach the part to a specific set of an exam.
     *
     * Without this the part lands in the exam's first set, which is what
     * single-set exams (and everything written before sets shipped) want.
     */
    public function forSet(ExamSet $set): static
    {
        return $this->state(fn (array $attributes) => [
            'exam_id' => $set->exam_id,
            'exam_set_id' => $set->id,
        ]);
    }

    /**
     * @param  int  $count  Number of questions
     * @param  int  $correctIndex  Which option index is correct
     */
    public function multipleChoice(int $count = 3, int $correctIndex = 1, int $points = 2): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'multiple_choice',
            'points' => $points,
            'questions' => collect(range(1, $count))->map(fn ($n) => [
                'text' => "Multiple choice question {$n}?",
                'type' => 'multiple_choice',
                'points' => $points,
                'options' => collect(range(0, 3))->map(fn ($i) => [
                    'text' => "Option {$i}",
                    'is_correct' => $i === $correctIndex,
                ])->all(),
            ])->all(),
        ]);
    }

    public function trueFalse(int $count = 2, bool $answer = true, int $points = 1): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'true_false',
            'points' => $points,
            'questions' => collect(range(1, $count))->map(fn ($n) => [
                'text' => "True or false statement {$n}.",
                'type' => 'true_false',
                'points' => $points,
                'options' => [
                    ['text' => 'True', 'is_correct' => $answer],
                    ['text' => 'False', 'is_correct' => ! $answer],
                ],
            ])->all(),
        ]);
    }

    /**
     * @param  array<int, string>  $answers  Correct answers, one per question.
     */
    public function identification(array $answers = ['Manila'], int $points = 3): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'identification',
            'points' => $points,
            'questions' => collect($answers)->map(fn ($answer, $i) => [
                'text' => 'Identification question '.($i + 1).'?',
                'type' => 'identification',
                'points' => $points,
                'correct_answer' => $answer,
            ])->all(),
        ]);
    }

    /**
     * @param  array<int, array{answer: string, points: int|float}>  $items
     */
    public function enumeration(array $items = [
        ['answer' => 'Item one', 'points' => 2],
        ['answer' => 'Item two', 'points' => 3],
    ], ?int $answerCount = null): static
    {
        $totalPoints = array_sum(array_column($items, 'points'));

        return $this->state(fn (array $attributes) => [
            'type' => QuestionType::Enumeration->value,
            'points' => $totalPoints,
            'questions' => [[
                'text' => 'List the required items.',
                'type' => QuestionType::Enumeration->value,
                'points' => $totalPoints,
                'enumeration_items' => $items,
                'answer_count' => $answerCount,
            ]],
        ]);
    }

    /**
     * Fill in the blanks question. Each blank stores one primary answer plus
     * optional accepted alternatives and its own points.
     *
     * @param  array<int, array{answer: string, accepted_answers?: array<int, string>, points: int|float}>  $blanks
     */
    public function fillInBlanks(array $blanks = [
        ['answer' => 'Paris', 'accepted_answers' => ['paris'], 'points' => 2],
        ['answer' => 'Tokyo', 'accepted_answers' => [], 'points' => 2],
    ]): static
    {
        $totalPoints = array_sum(array_column($blanks, 'points'));

        return $this->state(fn (array $attributes) => [
            'type' => QuestionType::FillInBlanks->value,
            'points' => $totalPoints,
            'questions' => [[
                'text' => 'The capital of France is [blank] and Japan is [blank].',
                'type' => QuestionType::FillInBlanks->value,
                'points' => $totalPoints,
                'blanks' => $blanks,
            ]],
        ]);
    }

    /**
     * Sequencing question. Items are stored in their correct order; the
     * student answer is a permutation of the original item indexes.
     *
     * @param  array<int, string>  $steps
     */
    public function sequencing(array $steps = [
        'Evaporation',
        'Condensation',
        'Precipitation',
        'Collection',
    ], int $stepPoints = 1): static
    {
        $items = collect($steps)->map(fn (string $step) => [
            'text' => $step,
            'points' => $stepPoints,
        ])->all();
        $totalPoints = $stepPoints * count($steps);

        return $this->state(fn (array $attributes) => [
            'type' => QuestionType::Sequencing->value,
            'points' => $totalPoints,
            'questions' => [[
                'text' => 'Arrange the water cycle steps in order.',
                'type' => QuestionType::Sequencing->value,
                'points' => $totalPoints,
                'sequence_items' => $items,
            ]],
        ]);
    }

    /**
     * @param  array<int, array{prompt: string, answer: string, points: int|float}>  $items
     */
    public function matching(array $items = [
        ['prompt' => 'Technical SEO', 'answer' => 'Crawlability', 'points' => 2],
        ['prompt' => 'On-page SEO', 'answer' => 'Content and headings', 'points' => 3],
    ]): static
    {
        $totalPoints = array_sum(array_column($items, 'points'));

        return $this->state(fn (array $attributes) => [
            'type' => QuestionType::Matching->value,
            'points' => $totalPoints,
            'questions' => [[
                'text' => 'Match each item with its description.',
                'type' => QuestionType::Matching->value,
                'points' => $totalPoints,
                'matching_items' => $items,
            ]],
        ]);
    }

    public function essay(int $count = 1, int $points = 10, string $gradingMethod = 'ai'): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'essay',
            'points' => $points,
            'questions' => collect(range(1, $count))->map(fn ($n) => [
                'text' => "Discuss topic {$n} in detail.",
                'type' => 'essay',
                'points' => $points,
                'grading_method' => $gradingMethod,
            ])->all(),
        ]);
    }

    /**
     * A part mixing every supported question type, in a known order:
     *   1: multiple_choice (correct index 1, 2pts)
     *   2: identification  ("Manila", 3pts)
     *   3: essay           (10pts)
     */
    public function mixed(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'mixed',
            'points' => 1,
            'questions' => [
                [
                    'text' => 'Mixed multiple choice?',
                    'type' => 'multiple_choice',
                    'points' => 2,
                    'options' => [
                        ['text' => 'Option 0', 'is_correct' => false],
                        ['text' => 'Option 1', 'is_correct' => true],
                    ],
                ],
                [
                    'text' => 'Mixed identification?',
                    'type' => 'identification',
                    'points' => 3,
                    'correct_answer' => 'Manila',
                ],
                [
                    'text' => 'Mixed essay?',
                    'type' => 'essay',
                    'points' => 10,
                    'grading_method' => 'ai',
                ],
            ],
        ]);
    }

    /**
     * Explicit question payload for bespoke cases.
     *
     * @param  array<int, array<string, mixed>>  $questions
     */
    public function withQuestions(array $questions): static
    {
        return $this->state(fn (array $attributes) => ['questions' => $questions]);
    }

    /**
     * Attach an uploaded image to the first question.
     */
    public function withImage(string $path = 'exam-questions/diagram.png'): static
    {
        return $this->state(function (array $attributes) use ($path) {
            $questions = $attributes['questions'] ?? [];

            if (isset($questions[0])) {
                $questions[0]['image_path'] = $path;
            }

            return ['questions' => $questions];
        });
    }
}
