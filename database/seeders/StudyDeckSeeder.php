<?php

namespace Database\Seeders;

use App\Enums\LessonItemType;
use App\Enums\StudyCardType;
use App\Enums\StudyDeckStatus;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\StudyDeck;
use App\Models\StudyDeckCategory;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Seeder;

class StudyDeckSeeder extends Seeder
{
    /**
     * Seed a small study hub with four categories, four published decks and
     * enough cards to try reviews, practice and category filtering.
     */
    public function run(): void
    {
        $owner = User::query()->where('email', 'admin@example.com')->first()
            ?? User::query()->where('is_admin', true)->orderBy('id')->first();

        if (! $owner) {
            $this->command?->warn('No administrator account found; skipping study deck demo data.');

            return;
        }

        $workspace = $owner->workspaces()
            ->whereNull('workspaces.archived_at')
            ->orderBy('workspaces.id')
            ->first()
            ?? Workspace::createForOwner($owner, 'Study Demo Workspace');

        $categories = $this->seedCategories($workspace, $owner);
        $course = $this->seedCourse($workspace, $owner);
        $lessons = $this->seedLessons($course, $workspace, $owner);

        foreach ($this->deckDefinitions() as $definition) {
            $lesson = $lessons[$definition['slug']];

            $deck = StudyDeck::withoutGlobalScopes()->firstOrCreate(
                [
                    'workspace_id' => $workspace->id,
                    'slug' => $definition['slug'],
                ],
                [
                    'admin_id' => $owner->id,
                    'title' => $definition['title'],
                    'description' => $definition['description'],
                    'subject' => $definition['subject'],
                    'study_deck_category_id' => $categories[$definition['category']]->id,
                    'estimated_minutes' => $definition['estimated_minutes'],
                    'status' => StudyDeckStatus::Published,
                    'source_type' => 'manual',
                    'source_lesson_id' => $lesson->id,
                    'new_cards_per_day' => 20,
                    'reviews_per_day' => 100,
                    'practice_mode' => 'self_rated',
                    'practice_xp' => 10,
                    'explain_with_echo' => true,
                    'published_at' => now(),
                ],
            );

            // Keep older seeded decks connected when the lesson seeder is added
            // to an environment that already has demo decks.
            if ($deck->source_lesson_id === null) {
                $deck->forceFill(['source_lesson_id' => $lesson->id])->save();
            }

            LessonItem::withoutGlobalScopes()->updateOrCreate(
                [
                    'lesson_id' => $lesson->id,
                    'study_deck_id' => $deck->id,
                ],
                [
                    'workspace_id' => $workspace->id,
                    'type' => LessonItemType::StudyDeck,
                    'title' => $deck->title,
                    'sort_order' => 1,
                    'is_required' => true,
                ],
            );

            if ($deck->cards()->exists()) {
                continue;
            }

            foreach ($definition['cards'] as $position => $card) {
                $deck->cards()->create([
                    'type' => $card['type'],
                    'front' => $card['front'],
                    'back' => $card['back'] ?? null,
                    'options' => $card['options'] ?? null,
                    'answer_text' => $card['answer_text'] ?? null,
                    'explanation' => $card['explanation'] ?? null,
                    'position' => $position,
                ]);
            }
        }
    }

    /**
     * @return array<string, StudyDeckCategory>
     */
    private function seedCategories(Workspace $workspace, User $owner): array
    {
        $categories = [];

        foreach ([
            [
                'name' => 'Algorithms',
                'slug' => 'algorithms',
                'description' => 'Sorting, searching and problem-solving patterns.',
                'sort_order' => 1,
            ],
            [
                'name' => 'Networks',
                'slug' => 'networks',
                'description' => 'Protocols, addressing and how data moves between systems.',
                'sort_order' => 2,
            ],
            [
                'name' => 'Databases',
                'slug' => 'databases',
                'description' => 'Schemas, queries and the relational model.',
                'sort_order' => 3,
            ],
            [
                'name' => 'Computer Systems',
                'slug' => 'computer-systems',
                'description' => 'Binary numbers, data representation and computer architecture.',
                'sort_order' => 4,
            ],
        ] as $definition) {
            $categories[$definition['slug']] = StudyDeckCategory::withoutGlobalScopes()->firstOrCreate(
                [
                    'workspace_id' => $workspace->id,
                    'slug' => $definition['slug'],
                ],
                [
                    'admin_id' => $owner->id,
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'sort_order' => $definition['sort_order'],
                ],
            );
        }

        return $categories;
    }

    private function seedCourse(Workspace $workspace, User $owner): Course
    {
        return Course::withoutGlobalScopes()->firstOrCreate(
            [
                'workspace_id' => $workspace->id,
                'name' => 'Computer Science Foundations',
            ],
            [
                'description' => 'Short, notes-first lessons that pair with the Study Hub decks. Read the ideas, then lock them in with review cards.',
                'total_lessons' => 0,
                'admin_id' => $owner->id,
            ],
        );
    }

    /**
     * @return array<string, Lesson>
     */
    private function seedLessons(Course $course, Workspace $workspace, User $owner): array
    {
        $module = CourseModule::withoutGlobalScopes()->firstOrCreate(
            [
                'course_id' => $course->id,
                'title' => 'Core Concepts',
            ],
            [
                'description' => 'One focused lesson for each study deck.',
                'sort_order' => 1,
                'workspace_id' => $workspace->id,
                'admin_id' => $owner->id,
            ],
        );

        $lessons = [];
        $position = 0;

        foreach ($this->deckDefinitions() as $definition) {
            $lesson = Lesson::withoutGlobalScopes()->updateOrCreate(
                [
                    'course_module_id' => $module->id,
                    'title' => $definition['lesson_title'],
                ],
                [
                    'content' => $this->lessonContent($definition['slug']),
                    'sort_order' => $position++,
                    'workspace_id' => $workspace->id,
                    'admin_id' => $owner->id,
                ] + $this->lessonMetadata($definition['slug']),
            );

            if (filled($lesson->content)) {
                LessonItem::withoutGlobalScopes()->updateOrCreate(
                    [
                        'lesson_id' => $lesson->id,
                        'type' => LessonItemType::Reading,
                    ],
                    [
                        'workspace_id' => $workspace->id,
                        'title' => 'Read the lesson',
                        'sort_order' => 0,
                        'estimated_minutes' => $lesson->estimated_minutes ?? 10,
                        'is_required' => true,
                        'body' => $lesson->content,
                    ],
                );
            }

            $lessons[$definition['slug']] = $lesson;
        }

        $lessonCount = Lesson::withoutGlobalScopes()
            ->whereIn('course_module_id', CourseModule::withoutGlobalScopes()
                ->where('course_id', $course->id)
                ->pluck('id'))
            ->count();

        $course->forceFill(['total_lessons' => $lessonCount])->save();

        return $lessons;
    }

    private function lessonContent(string $slug): string
    {
        return match ($slug) {
            'binary-numbers-data-representation' => <<<'HTML'
                <h2>Bits and binary place value</h2>
                <p>A bit is the smallest unit of digital information: it is either 0 or 1. Eight bits make a byte. Computers combine bits to represent numbers, text, colours, sound and many other kinds of data.</p>
                <p>Binary is base 2. Each position is a power of two, counted from the right starting at 2<sup>0</sup>. A digit of 1 means “include this place value”; a 0 means “leave it out.”</p>
                <pre><code>Binary:       1   1   0   1   0
                Place value: 16   8   4   2   1
                Calculation: 16 + 8 + 0 + 2 + 0 = 26</code></pre>
                <p>So 11010<sub>2</sub> is 26<sub>10</sub>. The subscript identifies the number base.</p>

                <h2>Convert decimal to binary</h2>
                <p>Find the largest power of two that fits, subtract it, and repeat with smaller powers. For 45, the selected values are 32, 8, 4 and 1:</p>
                <pre><code>45 = 32 + 8 + 4 + 1
                Place: 32  16   8   4   2   1
                Bit:    1   0   1   1   0   1</code></pre>
                <p>Therefore 45<sub>10</sub> = 101101<sub>2</sub>. Keep a 0 in every skipped place so the remaining digits stay aligned.</p>

                <h2>Add binary numbers</h2>
                <p>Work from right to left, just as in decimal. The key rule is 1 + 1 = 10<sub>2</sub>: write 0 and carry 1 into the next column. If there is already a carry, 1 + 1 + 1 = 11<sub>2</sub>.</p>
                <pre><code>   1011
                 + 0110
                 ------
                  10001</code></pre>
                <p>This is 11 + 6 = 17 in decimal. The extra leftmost bit is the final carry.</p>

                <h2>Signed integers and two's complement</h2>
                <p>A computer needs a convention for storing negative integers. In two's complement, the bit width is fixed: invert every bit of the positive value, then add 1.</p>
                <pre><code>+13 in 8 bits: 00001101
                Invert bits:   11110010
                Add 1:         11110011  = -13</code></pre>
                <p>With <em>n</em> bits, the signed range is −2<sup>n−1</sup> to 2<sup>n−1</sup> − 1. For eight bits, that is −128 through 127. The width matters: the same bit pattern can mean a different value when interpreted with a different number of bits.</p>

                <h3>Recognise overflow</h3>
                <p>Overflow happens when the true result is outside the range that the chosen bit width can store. In 8-bit signed arithmetic, 127 + 1 wraps to the bit pattern 10000000, which represents −128. The stored answer is therefore not the mathematical answer.</p>

                <h2>Use hexadecimal as a compact shorthand</h2>
                <p>Hexadecimal is base 16 and uses 0–9 plus A–F. One hex digit maps exactly to four bits, so it is easy to convert in groups:</p>
                <pre><code>3    A
                0011 1010</code></pre>
                <p>Thus 3A<sub>16</sub> = 00111010<sub>2</sub>. Hex makes long binary values easier to read without changing the underlying bits.</p>

                <h2>Bits represent more than numbers</h2>
                <p>The same 0s and 1s can be interpreted in different ways. A character encoding maps numbers to text characters; a colour format can assign a byte to each red, green and blue channel; and a sound file stores measurements taken over time. The format tells software what the bits mean.</p>

                <h2>Key takeaways</h2>
                <ul>
                    <li>Binary place values double from right to left: 1, 2, 4, 8, 16 and so on.</li>
                    <li>Convert bases by expanding place values or selecting powers of two.</li>
                    <li>Two's complement uses a fixed width, which determines both sign and range.</li>
                    <li>Overflow means the mathematical result cannot be represented at that width.</li>
                    <li>Each hexadecimal digit corresponds to a four-bit group.</li>
                </ul>
                HTML,
            'sorting-algorithms-deep-dive' => <<<'HTML'
                <h2>Why sorting matters</h2>
                <p>Sorting puts data in a predictable order so that later steps can search it, compare it, or display it consistently. The algorithm you choose controls how the work grows as the input gets larger.</p>

                <h2>Three questions to ask first</h2>
                <ol>
                    <li><strong>How much data?</strong> A few dozen items can use a simple algorithm. Millions of rows need one that scales.</li>
                    <li><strong>Do you need stability?</strong> A stable sort keeps equal items in their original order, which matters when sorting by several keys.</li>
                    <li><strong>What can you spend?</strong> Some algorithms trade extra memory for speed; others sort in place.</li>
                </ol>

                <h2>Meet the classics</h2>
                <p><strong>Merge sort</strong> splits the input in half until each piece has one item, then merges the sorted pieces. It always runs in O(n log n), is stable, and needs O(n) extra space.</p>
                <p><strong>Quicksort</strong> picks a pivot and partitions the remaining items around it. Its average time is O(n log n) and it sorts in place, but a consistently bad pivot can push it to O(n²).</p>
                <p><strong>Selection sort</strong> repeatedly finds the smallest remaining item and swaps it into place. It is easy to reason about but always costs O(n²), so it is mainly a teaching example.</p>

                <h2>Worked example</h2>
                <p>Imagine sorting the cards <code>7, 3, 9, 1</code>. Merge sort splits them into <code>7, 3</code> and <code>9, 1</code>, sorts each pair, then merges both sorted pairs. The merge step is where the order is rebuilt, so the algorithm spends most of its effort combining results rather than comparing everything with everything.</p>
                <blockquote>Rule of thumb: if you need a guaranteed O(n log n) and stability, reach for merge sort. If memory is tight and you can defend against bad pivots, quicksort is usually a strong choice.</blockquote>

                <h2>Key takeaways</h2>
                <ul>
                    <li>O(n log n) is the practical target for comparison sorting on large inputs.</li>
                    <li>Stability matters when multiple keys are sorted in stages.</li>
                    <li>Space, worst-case behaviour and pivot choice are part of the decision.</li>
                </ul>
                HTML,
            'the-tcp-ip-journey' => <<<'HTML'
                <h2>One request, four layers</h2>
                <p>When you open a web page, the browser, operating system and network hardware cooperate. The TCP/IP model breaks that cooperation into layers, and each layer adds the information the next one needs.</p>

                <h2>The layers at a glance</h2>
                <ul>
                    <li><strong>Application:</strong> HTTP, DNS and other protocols that give data meaning.</li>
                    <li><strong>Transport:</strong> TCP and UDP decide how two applications exchange data.</li>
                    <li><strong>Internet:</strong> IP addresses packets and moves them between networks.</li>
                    <li><strong>Link:</strong> Ethernet or Wi-Fi carries the packet across one physical hop.</li>
                </ul>

                <h2>What TCP adds</h2>
                <p>TCP opens a connection with a three-way handshake, numbers the bytes it sends, acknowledges what arrives, and retransmits anything that goes missing. That is why a browser can receive a complete file over an unreliable network.</p>

                <h2>Walk through a request</h2>
                <ol>
                    <li>DNS turns <code>example.com</code> into an IP address.</li>
                    <li>HTTP creates the request text.</li>
                    <li>TCP splits the request into numbered segments and guarantees delivery.</li>
                    <li>IP adds source and destination addresses and routes each packet.</li>
                    <li>The link layer frames the packet for the next hop.</li>
                </ol>
                <p>At the receiving end, the layers unwrap the message in reverse order. Each layer only reads the header it understands and passes the remaining payload upward.</p>
                <blockquote>TCP is reliable and connection-oriented. UDP is connectionless and does not guarantee delivery, which makes it useful when speed matters more than a perfect copy.</blockquote>

                <h2>Key takeaways</h2>
                <ul>
                    <li>Each layer has a job and adds its own header.</li>
                    <li>DNS resolves names; TCP guarantees delivery; IP routes packets.</li>
                    <li>The handshake and sequence numbers are what make TCP reliable.</li>
                </ul>
                HTML,
            'sql-joins-and-indexes' => <<<'HTML'
                <h2>Joins answer a set question</h2>
                <p>A join combines rows from two tables using a related column. The join type decides what happens when that relationship is missing on one side.</p>

                <h2>The four joins you will use most</h2>
                <ul>
                    <li><strong>INNER JOIN:</strong> keep only rows that match in both tables.</li>
                    <li><strong>LEFT JOIN:</strong> keep every row from the left table and fill missing right-side values with null.</li>
                    <li><strong>RIGHT JOIN:</strong> the mirror image of a left join.</li>
                    <li><strong>FULL OUTER JOIN:</strong> keep unmatched rows from both sides.</li>
                </ul>

                <h2>How the database actually answers</h2>
                <p>An INNER JOIN is a filtered Cartesian product at heart: every row on the left is paired with every row on the right, then pairs that fail the condition are discarded. Real optimisers choose a nested loop, hash join or merge join so they do not compare every pair literally.</p>

                <h2>Indexes are sorted lookup tables</h2>
                <p>An index stores key values in a structure the database can search quickly, usually a B-tree. A lookup that would scan a million rows can often become a few page reads. The trade-off is that every insert, update or delete must also maintain the index, and each index takes disk space.</p>

                <h2>Read the plan</h2>
                <p>Use <code>EXPLAIN</code> to see whether the database scans a table or seeks through an index. If a join column has no useful index, start there. If an index exists but is ignored, check the column order, data types and whether the query wraps the column in a function.</p>
                <blockquote>Index for the queries you actually run. A join can only use an index when the join condition and the index agree on columns and data types.</blockquote>

                <h2>Key takeaways</h2>
                <ul>
                    <li>Join type controls which unmatched rows survive.</li>
                    <li>The optimiser turns a logical join into a physical strategy.</li>
                    <li>Indexes speed reads but make writes more expensive.</li>
                </ul>
                HTML,
            default => '',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function lessonMetadata(string $slug): array
    {
        return match ($slug) {
            'binary-numbers-data-representation' => [
                'objectives' => [
                    'Read binary place values and convert between binary and decimal.',
                    'Add binary numbers and explain how carries work.',
                    'Use two’s complement to represent signed integers and identify overflow.',
                    'Convert between binary and hexadecimal and explain how bits represent other data.',
                ],
                'estimated_minutes' => 15,
                'key_takeaways' => [
                    'Binary place values are powers of two.',
                    'Two’s-complement range depends on the fixed bit width.',
                    'Hexadecimal is a compact way to write groups of four bits.',
                ],
            ],
            'sorting-algorithms-deep-dive' => [
                'objectives' => [
                    'Compare merge sort, quicksort, and selection sort by time and space complexity.',
                    'Identify when algorithm stability matters for multi-key sorting.',
                    'Explain why pivot choice controls quicksort worst-case behaviour.',
                ],
                'estimated_minutes' => 15,
                'key_takeaways' => [
                    'O(n log n) is the practical target for comparison sorting on large inputs.',
                    'Merge sort guarantees O(n log n) and stability with O(n) extra space.',
                    'Quicksort sorts in place but can degrade to O(n²) with poor pivots.',
                ],
            ],
            'the-tcp-ip-journey' => [
                'objectives' => [
                    'Describe the four layers of the TCP/IP model and each layer’s responsibility.',
                    'Explain how the TCP three-way handshake and sequence numbers guarantee delivery.',
                    'Compare connection-oriented TCP with connectionless UDP.',
                ],
                'estimated_minutes' => 15,
                'key_takeaways' => [
                    'Each layer adds its own header on send and unwraps it on receive.',
                    'DNS resolves names, TCP guarantees delivery, and IP routes packets.',
                    'Use TCP for reliability and UDP when low latency matters more.',
                ],
            ],
            'sql-joins-and-indexes' => [
                'objectives' => [
                    'Choose between INNER, LEFT, RIGHT, and FULL OUTER joins for relational queries.',
                    'Explain how B-tree indexes accelerate lookups while adding write overhead.',
                    'Use EXPLAIN to verify whether a query uses an index or scans a table.',
                ],
                'estimated_minutes' => 15,
                'key_takeaways' => [
                    'Join types control how unmatched rows are kept or discarded.',
                    'Indexes speed up reads at the cost of extra disk space and write maintenance.',
                    'Check EXPLAIN plans whenever a query or join runs slower than expected.',
                ],
            ],
            default => [],
        };
    }

    /**
     * @return array<int, array{
     *     slug: string,
     *     title: string,
     *     description: string,
     *     subject: string,
     *     category: string,
     *     estimated_minutes: int,
     *     cards: array<int, array{
     *         type: StudyCardType,
     *         front: string,
     *         back?: string,
     *         options?: array<int, array{label: string, text: string, is_correct: bool}>,
     *         answer_text?: string,
     *         explanation?: string
     *     }>
     * }>
     */
    private function deckDefinitions(): array
    {
        return [
            [
                'slug' => 'binary-numbers-data-representation',
                'title' => 'Binary Numbers & Data Representation',
                'lesson_title' => 'Binary Numbers and Data Representation',
                'description' => 'Build fluency with base-2 place value, decimal conversion, binary addition, two’s complement and hexadecimal.',
                'subject' => 'Computer Science',
                'category' => 'computer-systems',
                'estimated_minutes' => 25,
                'cards' => [
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'Which digits can a binary number use?',
                        'back' => 'Only 0 and 1. Binary is a base-2 number system.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What are the place values in binary, starting at the rightmost digit?',
                        'back' => 'Powers of two: 2⁰, 2¹, 2², 2³, and so on (1, 2, 4, 8, …).',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'Convert 11010₂ to decimal.',
                        'back' => '26. Expand it as 1×16 + 1×8 + 0×4 + 1×2 + 0×1.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'Convert 37₁₀ to binary.',
                        'back' => '100101₂, because 37 = 32 + 4 + 1.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What is 1011₂ + 0110₂?',
                        'back' => '10001₂ (17₁₀).',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'How does two’s complement represent a negative integer?',
                        'back' => 'At a fixed bit width, invert the bits of the positive value and add one.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What range can an 8-bit signed two’s-complement integer represent?',
                        'back' => '−128 through 127.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'How many binary bits does one hexadecimal digit represent?',
                        'back' => 'Four bits (a nibble). For example, 3A₁₆ = 0011 1010₂.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What does signed integer overflow mean?',
                        'back' => 'At a fixed bit width, adding two values with the same sign produces a value with the opposite sign. Equivalently, the carry into and out of the sign bit differ.',
                    ],
                ],
            ],
            [
                'slug' => 'sorting-algorithms-deep-dive',
                'title' => 'Sorting Algorithms Deep Dive',
                'lesson_title' => 'Sorting Algorithms: Choosing the Right Tool',
                'description' => 'Compare the classic sorting algorithms, their costs and the cases where each one wins.',
                'subject' => 'Computer Science',
                'category' => 'algorithms',
                'estimated_minutes' => 50,
                'cards' => [
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What is the average time complexity of quicksort?',
                        'back' => 'O(n log n).',
                    ],
                    [
                        'type' => StudyCardType::MultipleChoice,
                        'front' => 'Which sorting algorithm is stable and runs in O(n log n) time?',
                        'options' => [
                            ['label' => 'A', 'text' => 'Merge sort', 'is_correct' => true],
                            ['label' => 'B', 'text' => 'Quicksort', 'is_correct' => false],
                            ['label' => 'C', 'text' => 'Selection sort', 'is_correct' => false],
                        ],
                        'answer_text' => 'A',
                        'explanation' => 'Merge sort keeps equal elements in their original order and always splits the input in half.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'When does quicksort degrade to O(n²)?',
                        'back' => 'When the pivot consistently produces very unbalanced partitions, such as always choosing the smallest or largest element.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What does merge sort do after sorting its two halves?',
                        'back' => 'It merges the sorted halves in linear time.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What property makes a sorting algorithm stable?',
                        'back' => 'Equal elements keep their original relative order.',
                    ],
                ],
            ],
            [
                'slug' => 'the-tcp-ip-journey',
                'title' => 'The TCP/IP Journey',
                'lesson_title' => 'TCP/IP: From Request to Response',
                'description' => 'Follow a web request from application data through TCP segments and IP packets and back again.',
                'subject' => 'Computer Science',
                'category' => 'networks',
                'estimated_minutes' => 40,
                'cards' => [
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'Which layer of the TCP/IP model does HTTP live in?',
                        'back' => 'The application layer.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What does the TCP three-way handshake establish?',
                        'back' => 'A reliable connection: both sides agree on initial sequence numbers before data flows.',
                    ],
                    [
                        'type' => StudyCardType::MultipleChoice,
                        'front' => 'Which protocol resolves a domain name to an IP address?',
                        'options' => [
                            ['label' => 'A', 'text' => 'DNS', 'is_correct' => true],
                            ['label' => 'B', 'text' => 'DHCP', 'is_correct' => false],
                            ['label' => 'C', 'text' => 'ARP', 'is_correct' => false],
                        ],
                        'answer_text' => 'A',
                        'explanation' => 'DNS translates human-readable names into the IP addresses packets can be routed to.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'Why does TCP use sequence numbers?',
                        'back' => 'To order segments, detect missing data and reassemble the byte stream correctly.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What is the difference between TCP and UDP?',
                        'back' => 'TCP is connection-oriented and reliable; UDP is connectionless with no delivery guarantees.',
                    ],
                ],
            ],
            [
                'slug' => 'sql-joins-and-indexes',
                'title' => 'SQL Joins & Indexes',
                'lesson_title' => 'SQL Joins and Indexes: Reading the Plan',
                'description' => 'Join strategies, execution plans and the indexes that keep relational queries fast.',
                'subject' => 'Computer Science',
                'category' => 'databases',
                'estimated_minutes' => 55,
                'cards' => [
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What does an INNER JOIN return?',
                        'back' => 'Only rows with matching values in both tables.',
                    ],
                    [
                        'type' => StudyCardType::MultipleChoice,
                        'front' => 'Which join keeps every row from the left table, matching or not?',
                        'options' => [
                            ['label' => 'A', 'text' => 'LEFT JOIN', 'is_correct' => true],
                            ['label' => 'B', 'text' => 'INNER JOIN', 'is_correct' => false],
                            ['label' => 'C', 'text' => 'CROSS JOIN', 'is_correct' => false],
                        ],
                        'answer_text' => 'A',
                        'explanation' => 'LEFT JOIN preserves the left table and fills missing right-side columns with null.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What is an index?',
                        'back' => 'A data structure that speeds up lookups by storing keys in a search-friendly order, at the cost of extra writes and storage.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'Why can adding many indexes slow down writes?',
                        'back' => 'Every insert, update or delete must also update the indexes.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What does a primary key guarantee?',
                        'back' => 'Each row has a unique, non-null identifier within the table.',
                    ],
                ],
            ],
        ];
    }
}
