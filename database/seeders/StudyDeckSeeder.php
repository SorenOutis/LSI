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
use Database\Seeders\Curriculum\AiMachineLearningCurriculum;
use Database\Seeders\Curriculum\CourseCurriculum;
use Database\Seeders\Curriculum\OopDesignCurriculum;
use Database\Seeders\Curriculum\WebDevelopmentCurriculum;
use Illuminate\Database\Seeder;

class StudyDeckSeeder extends Seeder
{
    /**
     * Seed the Computer Science Foundations course with six categories, eight
     * published decks, illustrated lessons, and cards for review and practice.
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
            $this->seedDeckForLesson($definition, $lessons[$definition['slug']], $categories, $workspace, $owner);
        }

        foreach ($this->additionalCurricula() as $curriculum) {
            $this->seedCurriculum($curriculum, $categories, $workspace, $owner);
        }
    }

    /**
     * @return list<CourseCurriculum>
     */
    private function additionalCurricula(): array
    {
        return [
            new WebDevelopmentCurriculum,
            new AiMachineLearningCurriculum,
            new OopDesignCurriculum,
        ];
    }

    /**
     * @param  array<string, StudyDeckCategory>  $categories
     */
    private function seedCurriculum(
        CourseCurriculum $curriculum,
        array &$categories,
        Workspace $workspace,
        User $owner,
    ): void {
        foreach ($curriculum->categories() as $catDef) {
            $categories[$catDef['slug']] = StudyDeckCategory::withoutGlobalScopes()->firstOrCreate(
                [
                    'workspace_id' => $workspace->id,
                    'slug' => $catDef['slug'],
                ],
                [
                    'admin_id' => $owner->id,
                    'name' => $catDef['name'],
                    'description' => $catDef['description'],
                    'sort_order' => $catDef['sort_order'],
                ],
            );
        }

        $courseMeta = $curriculum->course();

        $course = Course::withoutGlobalScopes()->firstOrCreate(
            [
                'workspace_id' => $workspace->id,
                'name' => $courseMeta['name'],
            ],
            [
                'description' => $courseMeta['description'],
                'learner_badge_name' => $courseMeta['learner_badge_name'],
                'learner_badge_description' => $courseMeta['learner_badge_description'],
                'total_lessons' => 0,
                'admin_id' => $owner->id,
            ],
        );

        $module = CourseModule::withoutGlobalScopes()->firstOrCreate(
            [
                'course_id' => $course->id,
                'title' => $courseMeta['module_title'],
            ],
            [
                'description' => $courseMeta['module_description'],
                'sort_order' => 1,
                'workspace_id' => $workspace->id,
                'admin_id' => $owner->id,
            ],
        );

        $position = 0;

        foreach ($curriculum->topics() as $topic) {
            $lesson = Lesson::withoutGlobalScopes()->updateOrCreate(
                [
                    'course_module_id' => $module->id,
                    'title' => $topic['lesson_title'],
                ],
                [
                    'content' => $topic['content'],
                    'objectives' => $topic['objectives'],
                    'key_takeaways' => $topic['key_takeaways'],
                    'estimated_minutes' => $topic['lesson_minutes'],
                    'sort_order' => $position++,
                    'workspace_id' => $workspace->id,
                    'admin_id' => $owner->id,
                ],
            );

            LessonItem::withoutGlobalScopes()->updateOrCreate(
                [
                    'lesson_id' => $lesson->id,
                    'type' => LessonItemType::Reading,
                ],
                [
                    'workspace_id' => $workspace->id,
                    'title' => 'Read the lesson',
                    'sort_order' => 0,
                    'estimated_minutes' => $lesson->estimated_minutes ?? 15,
                    'is_required' => true,
                    'body' => $lesson->content,
                ],
            );

            $this->seedDeckForLesson($topic, $lesson, $categories, $workspace, $owner);
        }

        $lessonCount = Lesson::withoutGlobalScopes()
            ->whereIn('course_module_id', CourseModule::withoutGlobalScopes()
                ->where('course_id', $course->id)
                ->pluck('id'))
            ->count();

        $course->forceFill(['total_lessons' => $lessonCount])->save();
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  array<string, StudyDeckCategory>  $categories
     */
    private function seedDeckForLesson(
        array $definition,
        Lesson $lesson,
        array $categories,
        Workspace $workspace,
        User $owner,
    ): void {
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
            return;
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
            [
                'name' => 'Data Structures',
                'slug' => 'data-structures',
                'description' => 'Arrays, linked lists, hash tables, stacks, queues and trees.',
                'sort_order' => 5,
            ],
            [
                'name' => 'Security & Cryptography',
                'slug' => 'security',
                'description' => 'Hashing, encryption, HTTPS and defensive web engineering.',
                'sort_order' => 6,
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
                <figure>
                    <img src="/images/lessons/cs-foundations/binary-place-values.svg" alt="Diagram showing binary place values 16, 8, 4, 2, 1 for 11010 base 2 summing to 26, and 4-bit nibble grouping into hexadecimal 3A" loading="lazy">
                    <figcaption>Binary place values double from right to left, and every group of four bits maps cleanly to one hexadecimal digit.</figcaption>
                </figure>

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
                <figure>
                    <img src="/images/lessons/cs-foundations/merge-sort-tree.svg" alt="Merge sort divide and conquer tree splitting 7, 3, 9, 1 down to single items and merging them back into 1, 3, 7, 9" loading="lazy">
                    <figcaption>Merge sort splits the input in half down to single-element slices, then merges pairs in linear time.</figcaption>
                </figure>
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
                <figure>
                    <img src="/images/lessons/cs-foundations/tcp-ip-layers.svg" alt="Diagram of the four TCP/IP layers (Application, Transport, Internet, Link) beside the TCP SYN, SYN-ACK, ACK three-way handshake" loading="lazy">
                    <figcaption>Headers wrap the payload at each layer, while TCP’s three-way handshake establishes reliable delivery before data moves.</figcaption>
                </figure>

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
                <figure>
                    <img src="/images/lessons/cs-foundations/sql-joins-diagram.svg" alt="Four Venn diagrams illustrating INNER JOIN, LEFT JOIN, RIGHT JOIN, and FULL OUTER JOIN between Table A and Table B" loading="lazy">
                    <figcaption>Join types decide whether unmatched rows from the left table, right table, or both survive in the result set.</figcaption>
                </figure>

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
            'big-o-and-algorithm-analysis' => <<<'HTML'
                <h2>Why growth rate beats raw timing</h2>
                <p>Measuring how many milliseconds a function takes depends on the CPU, language runtime, and background load. Big-O notation strips away hardware noise and describes how the number of operations grows as the input size <em>n</em> gets large.</p>
                <figure>
                    <img src="/images/lessons/cs-foundations/big-o-growth-curves.svg" alt="Coordinate chart comparing Big-O growth curves for O(1), O(log n), O(n), O(n log n), and O(n squared)" loading="lazy">
                    <figcaption>As input size grows, the curve shape dominates: O(log n) barely climbs while O(n²) explodes.</figcaption>
                </figure>

                <h2>Common complexity classes</h2>
                <ul>
                    <li><strong>O(1) — Constant:</strong> looking up an array element by index or a hash table key takes the same work regardless of size.</li>
                    <li><strong>O(log n) — Logarithmic:</strong> binary search halves the remaining search space on every step.</li>
                    <li><strong>O(n) — Linear:</strong> scanning an unsorted list once grows directly with the number of items.</li>
                    <li><strong>O(n log n) — Linearithmic:</strong> efficient comparison sorts such as merge sort and heapsort.</li>
                    <li><strong>O(n²) — Quadratic:</strong> nested loops comparing every pair of items quickly become slow on large datasets.</li>
                </ul>

                <h2>Drop constants and lower-order terms</h2>
                <p>If an algorithm performs <code>3n² + 20n + 5</code> steps, its Big-O class is simply <code>O(n²)</code>. For large inputs, the highest-order term overwhelms both constant multipliers and smaller terms.</p>
                <pre><code>// Linear search: O(n) worst case
                for (item of items) {
                    if (item === target) return true;
                }

                // Binary search on a sorted array: O(log n)
                while (low <= high) {
                    mid = Math.floor((low + high) / 2);
                    if (items[mid] === target) return true;
                    if (items[mid] < target) low = mid + 1;
                    else high = mid - 1;
                }</code></pre>

                <h2>Time vs. space trade-offs</h2>
                <p>Algorithms also consume memory, described by space complexity. Caching computed results (memoisation) or storing a lookup map often trades O(n) extra memory to turn an O(n²) loop into O(n) time.</p>
                <blockquote>Rule of thumb: always check the worst-case growth rate when inputs come from users or external systems, not just the happy path.</blockquote>

                <h2>Key takeaways</h2>
                <ul>
                    <li>Big-O describes how work scales with input size, independent of hardware.</li>
                    <li>Drop constant factors and lower-order terms to focus on the dominant term.</li>
                    <li>Binary search achieves O(log n) by halving a sorted search space each step.</li>
                    <li>Extra memory can often buy dramatically faster runtime.</li>
                </ul>
                HTML,
            'core-data-structures' => <<<'HTML'
                <h2>Memory layout drives performance</h2>
                <p>A data structure is not just a container — it is a contract for how data is laid out in memory and which operations are cheap. Picking the right structure often simplifies your algorithm more than micro-optimising code.</p>
                <figure>
                    <img src="/images/lessons/cs-foundations/core-data-structures.svg" alt="Diagram showing memory layouts for an Array, Linked List, Hash Table, and Binary Search Tree" loading="lazy">
                    <figcaption>Contiguous arrays give instant indexed reads, linked lists rewire pointers, hash tables jump straight to buckets, and trees maintain sorted order.</figcaption>
                </figure>

                <h2>Arrays vs. linked lists</h2>
                <p>An <strong>array</strong> stores elements side by side in contiguous memory, so jumping to index <code>i</code> is O(1). Inserting in the middle costs O(n) because later elements must shift.</p>
                <p>A <strong>linked list</strong> stores each value in a node pointing to the next node. Inserting or removing at the head is O(1) by updating a pointer, but reaching the <em>k</em>-th element requires walking from the start in O(n).</p>

                <h2>Stacks and queues</h2>
                <ul>
                    <li><strong>Stack (LIFO):</strong> last in, first out — powers function call stacks, undo history, and bracket matching.</li>
                    <li><strong>Queue (FIFO):</strong> first in, first out — powers task queues, print spoolers, and breadth-first search.</li>
                </ul>

                <h2>Hash tables and binary search trees</h2>
                <p>A <strong>hash table</strong> runs a key through a hash function to compute a bucket index, delivering O(1) average lookup and insertion. Collisions occur when two keys map to the same bucket and are resolved via chaining or open addressing.</p>
                <p>A <strong>binary search tree (BST)</strong> keeps smaller keys in the left subtree and larger keys in the right subtree. When balanced, searching, inserting, and finding ranges all run in O(log n).</p>
                <blockquote>Choose a hash table when you need fast exact-key lookups, and a balanced tree when you also need sorted order or range queries.</blockquote>

                <h2>Key takeaways</h2>
                <ul>
                    <li>Arrays excel at O(1) indexed access and cache locality; linked lists excel at O(1) head updates.</li>
                    <li>Stacks are LIFO; queues are FIFO.</li>
                    <li>Hash tables offer O(1) average lookup by mapping keys directly to buckets.</li>
                    <li>Balanced binary search trees maintain sorted order with O(log n) operations.</li>
                </ul>
                HTML,
            'operating-systems-and-memory' => <<<'HTML'
                <h2>What an operating system manages</h2>
                <p>The operating system sits between your applications and physical hardware. It shares CPU cores fairly across running programs, isolates each program’s memory so a crash in one app cannot corrupt another, and coordinates disk and network I/O.</p>
                <figure>
                    <img src="/images/lessons/cs-foundations/os-memory-hierarchy.svg" alt="Pyramid of the computer memory hierarchy from CPU registers and caches down to RAM and SSD beside an operating system process state diagram" loading="lazy">
                    <figcaption>Faster memory sits closer to the CPU in smaller quantities, while the OS scheduler moves processes between Ready, Running, and Waiting states.</figcaption>
                </figure>

                <h2>Processes vs. threads</h2>
                <p>A <strong>process</strong> is a running program with its own isolated virtual address space, file handles, and resources. A <strong>thread</strong> is an execution path inside a process: threads in the same process share memory, which makes communication fast but requires locks or synchronisation to avoid race conditions.</p>

                <h2>Scheduling and process states</h2>
                <ol>
                    <li><strong>Ready:</strong> waiting in the scheduler queue for a CPU core.</li>
                    <li><strong>Running:</strong> actively executing instructions on a core.</li>
                    <li><strong>Waiting (Blocked):</strong> paused until an I/O event (disk read, network packet, timer) completes.</li>
                </ol>
                <p>Switching a core from one process to another is a <strong>context switch</strong>: the kernel saves registers and program state for the outgoing process and restores the next one.</p>

                <h2>The memory hierarchy and virtual memory</h2>
                <p>CPU registers respond in under a nanosecond, L1/L2/L3 caches in a few nanoseconds, RAM in roughly 100 nanoseconds, and SSDs in microseconds to milliseconds. Because hardware prefetches nearby bytes into cache lines, sequential memory access is dramatically faster than jumping randomly across memory.</p>
                <p><strong>Virtual memory</strong> gives every process the illusion of its own private, contiguous address space. The OS and CPU Memory Management Unit (MMU) translate virtual pages to physical RAM frames on the fly.</p>
                <blockquote>Threads share memory by default; processes do not. That isolation is why modern web browsers run tabs in separate processes.</blockquote>

                <h2>Key takeaways</h2>
                <ul>
                    <li>Processes isolate memory; threads share a process’s memory space.</li>
                    <li>The OS scheduler cycles processes through Ready, Running, and Waiting states via context switches.</li>
                    <li>Registers and CPU caches are tiny and blazing fast; RAM and SSDs trade speed for capacity.</li>
                    <li>Virtual memory protects processes from each other using page tables managed by the OS and MMU.</li>
                </ul>
                HTML,
            'hashing-encryption-and-web-security' => <<<'HTML'
                <h2>Encoding, hashing, and encryption are not the same</h2>
                <p>Many security bugs come from mixing up three different tools. <strong>Encoding</strong> (like Base64 or URL encoding) transforms data for safe transport with no secret key — anyone can reverse it. <strong>Hashing</strong> produces a fixed-length fingerprint that cannot be reversed. <strong>Encryption</strong> scrambles data with a key so only authorised parties can decrypt it.</p>
                <figure>
                    <img src="/images/lessons/cs-foundations/hashing-vs-encryption.svg" alt="Flow diagram comparing one-way password hashing with Argon2/SHA, symmetric AES encryption with a shared secret key, and asymmetric public/private key encryption" loading="lazy">
                    <figcaption>Hashing is one-way verification; symmetric encryption uses one shared key; asymmetric encryption separates public encryption from private decryption.</figcaption>
                </figure>

                <h2>Password hashing and salts</h2>
                <p>Never store plaintext or reversibly encrypted passwords. Instead, hash each password with a slow, memory-hard algorithm such as <strong>Argon2id</strong> or <strong>bcrypt</strong> combined with a unique random <strong>salt</strong>. A salt guarantees that two users with the same password produce completely different hashes and defeats precomputed rainbow tables.</p>

                <h2>Symmetric vs. asymmetric encryption and HTTPS</h2>
                <ul>
                    <li><strong>Symmetric encryption (AES):</strong> fast and ideal for bulk data, using the same secret key on both ends.</li>
                    <li><strong>Asymmetric encryption (RSA / Elliptic Curve):</strong> uses a public key to encrypt or verify signatures and a private key kept secret by its owner.</li>
                </ul>
                <p><strong>HTTPS (TLS)</strong> combines both: during the handshake, asymmetric cryptography verifies the server’s certificate and safely agrees on a fresh session key, and then fast symmetric encryption protects the rest of the HTTP traffic.</p>

                <h2>Three classic web vulnerabilities</h2>
                <ul>
                    <li><strong>SQL Injection:</strong> untrusted input alters a database query. Prevent it with parameterised queries / prepared statements.</li>
                    <li><strong>Cross-Site Scripting (XSS):</strong> attacker-supplied HTML or JavaScript runs in another user’s browser. Prevent it by escaping output and sanitising rich HTML.</li>
                    <li><strong>CSRF:</strong> a malicious site tricks a logged-in browser into submitting a state-changing request. Prevent it with CSRF tokens and <code>SameSite</code> cookies.</li>
                </ul>
                <blockquote>Use parameterised queries for SQL, output escaping for HTML, and Argon2id/bcrypt with per-user salts for passwords.</blockquote>

                <h2>Key takeaways</h2>
                <ul>
                    <li>Encoding is for formatting, hashing is one-way verification, and encryption protects confidentiality.</li>
                    <li>Always hash passwords with a per-user salt and a slow password-hashing algorithm.</li>
                    <li>HTTPS uses asymmetric crypto for trust and key exchange, then symmetric crypto for speed.</li>
                    <li>Parameterised queries, output escaping, and CSRF tokens block the most common web attacks.</li>
                </ul>
                HTML,
            'recursion-and-dynamic-programming' => <<<'HTML'
                <h2>Recursion breaks problems into smaller copies</h2>
                <p>A recursive function solves a problem by reducing it toward a <strong>base case</strong> that stops recursion. Every active call pushes a frame onto the call stack; without a reachable base case, the stack overflows.</p>
                <figure>
                    <img src="/images/lessons/cs-foundations/recursion-dp.svg" alt="Comparison of O(2^n) naive recursion versus O(n) dynamic programming with memoisation" loading="lazy">
                    <figcaption>Memoisation caches repeated subproblems so exponential call trees collapse into linear time.</figcaption>
                </figure>

                <h2>When dynamic programming shines</h2>
                <p>Two signs tell you dynamic programming (DP) fits: <strong>optimal substructure</strong> (an optimal answer builds from optimal sub-answers) and <strong>overlapping subproblems</strong> (naive recursion solves the exact same state many times).</p>
                <blockquote>Top-down memoisation adds a cache to recursion; bottom-up tabulation fills an array iteratively with zero recursion overhead.</blockquote>

                <h2>Key takeaways</h2>
                <ul>
                    <li>Every recursive function needs a base case and progress toward it.</li>
                    <li>Dynamic programming caches overlapping subproblems to avoid repeated work.</li>
                    <li>DP trades O(n) or O(n·m) memory for exponential-to-polynomial speedups.</li>
                </ul>
                HTML,
            'graph-algorithms-bfs-dfs' => <<<'HTML'
                <h2>Modelling relationships as graphs</h2>
                <p>A graph consists of <strong>vertices</strong> (nodes) connected by <strong>edges</strong> (directed or undirected, weighted or unweighted). Social networks, road maps, course prerequisites, and package dependencies are all graphs.</p>
                <figure>
                    <img src="/images/lessons/cs-foundations/graph-traversal.svg" alt="Grid comparing BFS, DFS, Dijkstra shortest path, and Directed Acyclic Graphs" loading="lazy">
                    <figcaption>BFS uses a queue for shortest unweighted paths; DFS uses a stack/recursion; Dijkstra uses a priority queue for weighted paths.</figcaption>
                </figure>

                <h2>BFS, DFS, and shortest paths</h2>
                <ul>
                    <li><strong>BFS (Queue):</strong> explores level by level and finds the fewest-hop path in unweighted graphs in O(V + E).</li>
                    <li><strong>DFS (Stack / Recursion):</strong> dives deep along one branch — ideal for cycle detection and topological sorting of DAGs.</li>
                    <li><strong>Dijkstra’s algorithm (Min-Heap):</strong> finds shortest paths when all edge weights are non-negative.</li>
                </ul>
                <blockquote>Always track a visited set during graph traversal so cycles do not trap your algorithm in an infinite loop.</blockquote>

                <h2>Key takeaways</h2>
                <ul>
                    <li>BFS guarantees shortest paths on unweighted graphs; Dijkstra handles non-negative weights.</li>
                    <li>DFS powers cycle detection, connected components, and topological sort.</li>
                    <li>Both BFS and DFS run in O(V + E) time with adjacency lists.</li>
                </ul>
                HTML,
            'compilers-and-execution-models' => <<<'HTML'
                <h2>How human code becomes CPU instructions</h2>
                <p>CPUs only execute binary machine instructions. Whether you write Rust, Java, PHP, or JavaScript, a toolchain translates your source text through lexical analysis, parsing into an Abstract Syntax Tree (AST), optimisation, and code generation or bytecode execution.</p>
                <figure>
                    <img src="/images/lessons/cs-foundations/compilers-execution.svg" alt="Four-stage compiler pipeline: Lexer, Parser (AST), Optimiser (IR), and Codegen / VM" loading="lazy">
                    <figcaption>Lexing tokenises characters, parsing builds an AST, optimisation simplifies IR, and codegen/JIT produces executable instructions.</figcaption>
                </figure>

                <h2>Ahead-of-Time (AOT) vs. Interpreters & JIT</h2>
                <p><strong>AOT compilers</strong> (C, C++, Go, Rust) emit native binaries before deployment for fast startup and predictable performance. <strong>VMs and JIT compilers</strong> (V8 JS, JVM, PHP OPcache/JIT) compile hot code paths at runtime using live type feedback.</p>
                <blockquote>Static type checkers catch entire classes of bugs during compilation before a single user runs your code.</blockquote>

                <h2>Key takeaways</h2>
                <ul>
                    <li>Lexers emit tokens; parsers build an Abstract Syntax Tree (AST).</li>
                    <li>AOT compiles ahead of time; JIT compiles hot functions at runtime.</li>
                    <li>Bytecode VMs trade a little warmup time for portability and dynamic optimisation.</li>
                </ul>
                HTML,
            'concurrency-and-deadlocks' => <<<'HTML'
                <h2>Coordinating work that overlaps in time</h2>
                <p><strong>Concurrency</strong> is structuring a program to deal with many tasks at once; <strong>parallelism</strong> is executing multiple tasks simultaneously on separate CPU cores. Whenever concurrent tasks mutate shared state without synchronisation, <strong>race conditions</strong> appear.</p>
                <figure>
                    <img src="/images/lessons/cs-foundations/concurrency-deadlocks.svg" alt="Grid illustrating Race Conditions, Mutex & Semaphore, Deadlock Cycles, and Message Passing" loading="lazy">
                    <figcaption>Synchronise shared state with locks or avoid shared mutable memory altogether using message-passing queues.</figcaption>
                </figure>

                <h2>Preventing deadlocks</h2>
                <p>A <strong>deadlock</strong> occurs when two threads each hold a lock the other needs and wait forever. Acquiring multiple locks in a single consistent global order (or using message queues / immutable data) breaks the circular wait condition.</p>
                <blockquote>The easiest shared-memory race condition to fix is the one you avoid by passing immutable messages through a queue.</blockquote>

                <h2>Key takeaways</h2>
                <ul>
                    <li>Concurrency is task structure; parallelism is simultaneous hardware execution.</li>
                    <li>Mutexes enforce exclusive access; semaphores bound concurrent capacity.</li>
                    <li>Consistent lock ordering prevents circular-wait deadlocks.</li>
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
            'big-o-and-algorithm-analysis' => [
                'objectives' => [
                    'Interpret common Big-O complexity classes from O(1) to O(n²).',
                    'Simplify operation counts by dropping constants and lower-order terms.',
                    'Contrast linear search with binary search and evaluate time-vs-space trade-offs.',
                ],
                'estimated_minutes' => 15,
                'key_takeaways' => [
                    'Big-O captures how runtime or memory grows as input size increases.',
                    'Halving a sorted search space each step produces O(log n) behaviour.',
                    'Caching or lookup maps often trade O(n) space for faster runtime.',
                ],
            ],
            'core-data-structures' => [
                'objectives' => [
                    'Compare arrays and linked lists by memory layout, indexing, and insertion cost.',
                    'Distinguish LIFO stacks from FIFO queues and identify real-world uses.',
                    'Explain how hash tables achieve O(1) average lookup and when balanced trees are preferred.',
                ],
                'estimated_minutes' => 15,
                'key_takeaways' => [
                    'Arrays offer O(1) indexed access; linked lists offer O(1) head insertion.',
                    'Stacks follow LIFO ordering while queues follow FIFO ordering.',
                    'Hash tables optimise exact lookups; balanced BSTs preserve sorted order.',
                ],
            ],
            'operating-systems-and-memory' => [
                'objectives' => [
                    'Distinguish isolated processes from shared-memory threads.',
                    'Trace how the OS scheduler moves processes across Ready, Running, and Waiting states.',
                    'Explain the speed-versus-capacity trade-off across registers, caches, RAM, and SSDs.',
                ],
                'estimated_minutes' => 15,
                'key_takeaways' => [
                    'Processes have isolated virtual address spaces; threads share memory inside a process.',
                    'Context switches let the OS multiplex many processes across finite CPU cores.',
                    'Memory closer to the CPU is smaller and orders of magnitude faster.',
                ],
            ],
            'hashing-encryption-and-web-security' => [
                'objectives' => [
                    'Differentiate encoding, one-way hashing, symmetric encryption, and asymmetric encryption.',
                    'Explain why passwords require salted, memory-hard hashing rather than plain encryption.',
                    'Identify how HTTPS uses TLS and how to prevent SQL injection, XSS, and CSRF.',
                ],
                'estimated_minutes' => 15,
                'key_takeaways' => [
                    'Encoding is reversible without a secret; hashing is one-way; encryption uses keys.',
                    'Per-user salts and Argon2id/bcrypt protect stored password hashes.',
                    'Parameterised queries, HTML escaping, and CSRF tokens prevent common web exploits.',
                ],
            ],
            'recursion-and-dynamic-programming' => [
                'objectives' => [
                    'Identify base cases and recursive cases to prevent stack overflow.',
                    'Recognise overlapping subproblems that benefit from dynamic programming.',
                    'Contrast top-down memoisation with bottom-up tabulation.',
                ],
                'estimated_minutes' => 15,
                'key_takeaways' => [
                    'Every recursive function needs a base case that terminates recursion.',
                    'Dynamic programming caches subproblem results to eliminate duplicate work.',
                    'Memoisation turns O(2ⁿ) naive Fibonacci into O(n).',
                ],
            ],
            'graph-algorithms-bfs-dfs' => [
                'objectives' => [
                    'Choose between BFS, DFS, and Dijkstra’s algorithm for graph problems.',
                    'Explain why a visited set is essential when traversing graphs with cycles.',
                    'Use topological sorting on Directed Acyclic Graphs (DAGs).',
                ],
                'estimated_minutes' => 15,
                'key_takeaways' => [
                    'BFS finds shortest paths in unweighted graphs; Dijkstra handles weighted edges.',
                    'DFS powers cycle detection and topological sorting.',
                    'Adjacency-list BFS and DFS run in O(V + E) time.',
                ],
            ],
            'compilers-and-execution-models' => [
                'objectives' => [
                    'Trace source code through lexing, parsing (AST), optimisation, and code generation.',
                    'Compare Ahead-of-Time (AOT) compilation with bytecode VMs and JIT compilation.',
                    'Explain how static type checking catches bugs before runtime.',
                ],
                'estimated_minutes' => 15,
                'key_takeaways' => [
                    'Lexers produce tokens; parsers construct an Abstract Syntax Tree.',
                    'AOT emits native binaries upfront; JIT optimises hot paths at runtime.',
                    'Intermediate representations decouple language frontends from CPU targets.',
                ],
            ],
            'concurrency-and-deadlocks' => [
                'objectives' => [
                    'Distinguish concurrency from parallelism and identify race conditions.',
                    'Compare mutexes, semaphores, and message-passing queues.',
                    'Explain the circular-wait deadlock and how lock ordering prevents it.',
                ],
                'estimated_minutes' => 15,
                'key_takeaways' => [
                    'Unsynchronised shared mutable state causes race conditions.',
                    'Mutexes grant exclusive access; semaphores cap N concurrent workers.',
                    'Consistent lock ordering or message passing prevents deadlocks.',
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
            [
                'slug' => 'big-o-and-algorithm-analysis',
                'title' => 'Big-O & Algorithm Analysis',
                'lesson_title' => 'Big-O Notation: Measuring How Code Scales',
                'description' => 'Reason about O(1), O(log n), O(n), O(n log n) and O(n²) growth curves and time-versus-space trade-offs.',
                'subject' => 'Computer Science',
                'category' => 'algorithms',
                'estimated_minutes' => 30,
                'cards' => [
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What does Big-O notation describe?',
                        'back' => 'How an algorithm’s runtime or memory usage grows as the input size n becomes large, independent of specific hardware.',
                    ],
                    [
                        'type' => StudyCardType::MultipleChoice,
                        'front' => 'What is the worst-case time complexity of binary search on a sorted array of n items?',
                        'options' => [
                            ['label' => 'A', 'text' => 'O(log n)', 'is_correct' => true],
                            ['label' => 'B', 'text' => 'O(n)', 'is_correct' => false],
                            ['label' => 'C', 'text' => 'O(1)', 'is_correct' => false],
                        ],
                        'answer_text' => 'A',
                        'explanation' => 'Binary search cuts the remaining search interval in half on every comparison.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'How do you simplify 4n² + 15n + 8 in Big-O notation?',
                        'back' => 'O(n²), by dropping constant factors and lower-order terms.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'Give an example of an O(1) constant-time operation.',
                        'back' => 'Reading an array element by its numeric index or looking up a key in a hash table on average.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What is a time-space trade-off?',
                        'back' => 'Using extra memory (such as a cache or lookup map) to reduce the number of computation steps needed.',
                    ],
                ],
            ],
            [
                'slug' => 'core-data-structures',
                'title' => 'Core Data Structures',
                'lesson_title' => 'Data Structures: Arrays, Lists, Hash Maps, and Trees',
                'description' => 'Compare contiguous arrays, pointer-based linked lists, stacks, queues, hash tables and binary search trees.',
                'subject' => 'Computer Science',
                'category' => 'data-structures',
                'estimated_minutes' => 35,
                'cards' => [
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'Why is accessing an array element by index O(1)?',
                        'back' => 'Elements are stored contiguously in memory, so the address is computed directly as base + index × element size.',
                    ],
                    [
                        'type' => StudyCardType::MultipleChoice,
                        'front' => 'Which data structure follows First-In, First-Out (FIFO) ordering?',
                        'options' => [
                            ['label' => 'A', 'text' => 'Queue', 'is_correct' => true],
                            ['label' => 'B', 'text' => 'Stack', 'is_correct' => false],
                            ['label' => 'C', 'text' => 'Binary search tree', 'is_correct' => false],
                        ],
                        'answer_text' => 'A',
                        'explanation' => 'A queue removes items in the same order they were added (FIFO), whereas a stack is LIFO.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What is a hash collision in a hash table?',
                        'back' => 'When two different keys hash to the same bucket index and must be resolved via chaining or open addressing.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'When is inserting at the head faster in a linked list than in an array?',
                        'back' => 'A linked list updates one pointer in O(1), whereas an array must shift all existing elements in O(n).',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What ordering rule does a binary search tree maintain?',
                        'back' => 'All keys in the left subtree are smaller than the node’s key, and all keys in the right subtree are larger.',
                    ],
                ],
            ],
            [
                'slug' => 'operating-systems-and-memory',
                'title' => 'Operating Systems & Memory Hierarchy',
                'lesson_title' => 'Operating Systems: Processes, Threads, and Memory',
                'description' => 'Understand processes, threads, CPU scheduling, caches, RAM and virtual memory.',
                'subject' => 'Computer Science',
                'category' => 'computer-systems',
                'estimated_minutes' => 35,
                'cards' => [
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What is the key memory difference between a process and a thread?',
                        'back' => 'Each process has its own isolated virtual address space, while threads inside the same process share memory.',
                    ],
                    [
                        'type' => StudyCardType::MultipleChoice,
                        'front' => 'Which memory tier is fastest and closest to the CPU?',
                        'options' => [
                            ['label' => 'A', 'text' => 'CPU registers', 'is_correct' => true],
                            ['label' => 'B', 'text' => 'Main memory (RAM)', 'is_correct' => false],
                            ['label' => 'C', 'text' => 'NVMe SSD', 'is_correct' => false],
                        ],
                        'answer_text' => 'A',
                        'explanation' => 'CPU registers respond in under a nanosecond, faster than L1/L2/L3 caches, RAM, or SSDs.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What happens during an OS context switch?',
                        'back' => 'The kernel saves the outgoing process’s registers and execution state and restores another ready process onto the CPU core.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'Why does a running process move into the Waiting (Blocked) state?',
                        'back' => 'It is waiting for an external event such as disk I/O, a network packet, or a timer to complete.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What problem does virtual memory solve?',
                        'back' => 'It gives each process a private address space and isolates processes from reading or corrupting each other’s memory.',
                    ],
                ],
            ],
            [
                'slug' => 'hashing-encryption-and-web-security',
                'title' => 'Hashing, Encryption & Web Security',
                'lesson_title' => 'Cryptography Basics: Hashing, Encryption, and HTTPS',
                'description' => 'Separate encoding, salted password hashing, symmetric/asymmetric encryption, TLS and core web defences.',
                'subject' => 'Computer Science',
                'category' => 'security',
                'estimated_minutes' => 35,
                'cards' => [
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'Why should passwords be hashed with a unique random salt?',
                        'back' => 'A unique salt ensures identical passwords produce different hashes and prevents precomputed rainbow-table attacks.',
                    ],
                    [
                        'type' => StudyCardType::MultipleChoice,
                        'front' => 'Which defence directly prevents SQL injection?',
                        'options' => [
                            ['label' => 'A', 'text' => 'Parameterised queries (prepared statements)', 'is_correct' => true],
                            ['label' => 'B', 'text' => 'Base64 encoding user input', 'is_correct' => false],
                            ['label' => 'C', 'text' => 'Minifying JavaScript bundles', 'is_correct' => false],
                        ],
                        'answer_text' => 'A',
                        'explanation' => 'Parameterised queries separate SQL structure from bound data values so user input cannot alter the query.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'How does symmetric encryption differ from asymmetric encryption?',
                        'back' => 'Symmetric encryption uses one shared secret key to encrypt and decrypt; asymmetric encryption uses a linked public and private key pair.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'Why is Base64 not encryption?',
                        'back' => 'Base64 is a reversible encoding format with no secret key; anyone can decode it immediately.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'How does HTTPS (TLS) combine asymmetric and symmetric cryptography?',
                        'back' => 'It uses asymmetric cryptography during the handshake to verify identity and agree on a session key, then fast symmetric encryption for traffic.',
                    ],
                ],
            ],
            [
                'slug' => 'recursion-and-dynamic-programming',
                'title' => 'Recursion & Dynamic Programming',
                'lesson_title' => 'Recursion, Memoisation, and Dynamic Programming',
                'description' => 'Master base cases, call stacks, overlapping subproblems, and memoisation.',
                'subject' => 'Computer Science',
                'category' => 'algorithms',
                'estimated_minutes' => 35,
                'cards' => [
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What happens if a recursive function lacks a reachable base case?',
                        'back' => 'It keeps pushing frames onto the call stack until it crashes with a stack overflow.',
                    ],
                    [
                        'type' => StudyCardType::MultipleChoice,
                        'front' => 'What two properties signal that dynamic programming can speed up a recursive problem?',
                        'options' => [
                            ['label' => 'A', 'text' => 'Optimal substructure and overlapping subproblems', 'is_correct' => true],
                            ['label' => 'B', 'text' => 'Global mutable variables and infinite loops', 'is_correct' => false],
                            ['label' => 'C', 'text' => 'Random pivots and hash collisions', 'is_correct' => false],
                        ],
                        'answer_text' => 'A',
                        'explanation' => 'DP caches overlapping subproblem results and builds optimal solutions from optimal sub-answers.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'How does memoisation differ from bottom-up tabulation?',
                        'back' => 'Memoisation caches results top-down during recursion; tabulation fills a table iteratively from smallest subproblems up.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What is the time complexity of memoised Fibonacci(n) vs. naive recursive Fibonacci(n)?',
                        'back' => 'O(n) with memoisation compared to exponential O(2ⁿ) for naive recursion.',
                    ],
                ],
            ],
            [
                'slug' => 'graph-algorithms-bfs-dfs',
                'title' => 'Graph Algorithms: BFS, DFS & Shortest Paths',
                'lesson_title' => 'Graph Traversal: BFS, DFS, and Dijkstra’s Algorithm',
                'description' => 'Navigate networks, trees, and weighted graphs using queues, stacks, and min-heaps.',
                'subject' => 'Computer Science',
                'category' => 'algorithms',
                'estimated_minutes' => 35,
                'cards' => [
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'Why does BFS guarantee the shortest path in an unweighted graph?',
                        'back' => 'Its FIFO queue explores all vertices at distance k before any vertex at distance k + 1.',
                    ],
                    [
                        'type' => StudyCardType::MultipleChoice,
                        'front' => 'Which algorithm finds shortest paths on graphs with non-negative edge weights?',
                        'options' => [
                            ['label' => 'A', 'text' => 'Dijkstra’s algorithm', 'is_correct' => true],
                            ['label' => 'B', 'text' => 'Selection sort', 'is_correct' => false],
                            ['label' => 'C', 'text' => 'Binary search', 'is_correct' => false],
                        ],
                        'answer_text' => 'A',
                        'explanation' => 'Dijkstra greedily expands the lowest-distance unvisited node using a min-heap.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What is a Directed Acyclic Graph (DAG)?',
                        'back' => 'A directed graph with no cycles, allowing a valid topological ordering of its nodes.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'Why must BFS and DFS maintain a visited set on general graphs?',
                        'back' => 'To prevent revisiting nodes in cycles and looping forever.',
                    ],
                ],
            ],
            [
                'slug' => 'compilers-and-execution-models',
                'title' => 'Compilers & Execution Models',
                'lesson_title' => 'Compilers, ASTs, Bytecode VMs, and JIT',
                'description' => 'Follow source code through lexing, parsing, optimisation, AOT compilation, and JIT.',
                'subject' => 'Computer Science',
                'category' => 'computer-systems',
                'estimated_minutes' => 30,
                'cards' => [
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What does a lexer produce from raw source code?',
                        'back' => 'A flat stream of tokens (keywords, identifiers, literals, operators) for the parser.',
                    ],
                    [
                        'type' => StudyCardType::MultipleChoice,
                        'front' => 'What tree structure does a parser build from a token stream?',
                        'options' => [
                            ['label' => 'A', 'text' => 'Abstract Syntax Tree (AST)', 'is_correct' => true],
                            ['label' => 'B', 'text' => 'B-Tree index', 'is_correct' => false],
                            ['label' => 'C', 'text' => 'Heap priority queue', 'is_correct' => false],
                        ],
                        'answer_text' => 'A',
                        'explanation' => 'The parser checks grammar rules and produces an AST representing the program’s structure.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'How does a JIT compiler speed up an interpreted language?',
                        'back' => 'It detects frequently executed ("hot") bytecode paths at runtime and compiles them into native machine code.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'Give one advantage of Ahead-of-Time (AOT) compilation.',
                        'back' => 'Fast startup time and predictable native execution without runtime compiler warmup.',
                    ],
                ],
            ],
            [
                'slug' => 'concurrency-and-deadlocks',
                'title' => 'Concurrency & Deadlocks',
                'lesson_title' => 'Concurrency: Race Conditions, Locks, and Deadlocks',
                'description' => 'Coordinate multi-threaded work safely with mutexes, semaphores, and message passing.',
                'subject' => 'Computer Science',
                'category' => 'computer-systems',
                'estimated_minutes' => 35,
                'cards' => [
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What is the difference between concurrency and parallelism?',
                        'back' => 'Concurrency is structuring tasks to make overlapping progress; parallelism is running multiple tasks at the exact same instant on multiple cores.',
                    ],
                    [
                        'type' => StudyCardType::MultipleChoice,
                        'front' => 'Which simple rule prevents circular-wait deadlocks when threads need two locks?',
                        'options' => [
                            ['label' => 'A', 'text' => 'Always acquire locks in the same consistent global order', 'is_correct' => true],
                            ['label' => 'B', 'text' => 'Disable all locks completely', 'is_correct' => false],
                            ['label' => 'C', 'text' => 'Acquire locks in random order', 'is_correct' => false],
                        ],
                        'answer_text' => 'A',
                        'explanation' => 'A consistent global lock ordering makes circular wait impossible.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'What is a race condition?',
                        'back' => 'A bug where program correctness depends on the unpredictable timing of unsynchronised concurrent reads and writes to shared state.',
                    ],
                    [
                        'type' => StudyCardType::Basic,
                        'front' => 'How does a mutex differ from a semaphore?',
                        'back' => 'A mutex allows only one owner at a time; a semaphore maintains a counter allowing up to N concurrent permits.',
                    ],
                ],
            ],
        ];
    }
}
