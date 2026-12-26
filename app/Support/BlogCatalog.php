<?php

namespace App\Support;

/**
 * Curated catalog of original public teaching, study-science, and IT/CS guides.
 *
 * Powers /blog, /blog/{slug}, and the dynamic sitemap so learners and educators
 * can read practical, classroom-tested guides without signing in.
 */
final class BlogCatalog
{
    public const CATEGORY_TEACHING = 'Teaching & Assessment';

    public const CATEGORY_STUDY = 'Study Science';

    public const CATEGORY_IT = 'IT & CS Guides';

    /**
     * @return list<string>
     */
    public static function categories(): array
    {
        return [
            self::CATEGORY_TEACHING,
            self::CATEGORY_STUDY,
            self::CATEGORY_IT,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            [
                'slug' => 'assessment-to-next-lesson',
                'title' => 'From Assessment to Next Lesson — How LSI Closes the Loop',
                'excerpt' => 'A practical framework for turning quiz and exam responses into clear next steps: collect evidence, spot misconceptions early, and deliver section-targeted follow-up while the lesson is still fresh.',
                'category' => self::CATEGORY_TEACHING,
                'readTime' => '7 min read',
                'publishedAt' => '2026-09-03',
                'updatedAt' => '2026-12-27',
                'isPillar' => true,
                'sections' => [],
                'takeaways' => [],
                'faqs' => [],
            ],
            [
                'slug' => 'spaced-repetition-for-exam-retention',
                'title' => 'Spaced Repetition for Exam Retention: A Student Field Guide',
                'excerpt' => 'Why rereading notes fades within days and how interval-based active recall helps students remember formulas, SQL syntax, and theory all the way through finals.',
                'category' => self::CATEGORY_STUDY,
                'readTime' => '6 min read',
                'publishedAt' => '2026-10-12',
                'updatedAt' => '2026-12-27',
                'isPillar' => false,
                'sections' => [
                    [
                        'heading' => 'Why Cramming Feels Productive (and Still Fails)',
                        'paragraphs' => [
                            'When you reread highlighted notes the night before a midterm, every sentence feels familiar. Psychologists call that feeling fluency illusion: your brain mistakes recognition on the page for the ability to pull the answer out from memory during a blank exam.',
                            'Spaced repetition solves this by reversing the effort. Instead of reviewing everything once at maximum length, you test yourself briefly right before you are about to forget each concept. Every successful retrieval strengthens the memory trace and widens the gap until the next review.',
                        ],
                        'bullets' => [
                            'Day 1: Learn the concept and write concise question-answer flashcards.',
                            'Day 2: Recall the answer out loud or on paper before flipping the card.',
                            'Day 4 to 7: Review only the items that felt hesitant or incorrect.',
                            'Day 14+: Space mature cards across weeks while adding new exam topics.',
                        ],
                    ],
                    [
                        'heading' => 'How to Write Flashcards That Actually Test Understanding',
                        'paragraphs' => [
                            'Weak flashcards copy entire textbook paragraphs onto the back of a card. Strong flashcards ask for one specific decision, trade-off, command, or reasoning step.',
                            'Compare "Explain SQL joins" with "Which SQL join returns every row from the left table and NULL for unmatched right-table columns?". The second card takes five seconds to test and gives you unambiguous pass/fail feedback.',
                        ],
                        'code' => "Weak card:\n  Q: What is HTTP status code 403?\n  A: Forbidden — server understood the request but refuses to authorize it...\n\nStrong card:\n  Q: 401 vs 403 — which means authenticated but missing permission?\n  A: 403 Forbidden (401 means unauthenticated / missing valid credentials).",
                    ],
                    [
                        'heading' => 'Building a 10-Minute Daily Review Habit',
                        'paragraphs' => [
                            'Consistency beats volume. Ten focused minutes before class or on your commute keeps overdue cards small enough that you never burn out. Once a deck crosses 150 overdue cards, most students abandon it entirely.',
                            'Pair your review session with a fixed cue—after morning coffee, right after dinner, or immediately before opening your LMS dashboard. Small daily caps protect your streak and make exam week a light polish instead of an emergency.',
                        ],
                        'tip' => 'If you miss a card twice in a row, do not just tap "Again" blindly. Rewrite the prompt in simpler words or add one concrete example you personally recognize.',
                    ],
                ],
                'takeaways' => [
                    'Active recall beats passive rereading for long-term exam performance.',
                    'Keep each card atomic: one question, one crisp, verifiable answer.',
                    'Protect a short 10-minute daily cap instead of cramming once a week.',
                ],
                'faqs' => [
                    [
                        'question' => 'When should I start spaced repetition before an exam?',
                        'answer' => 'Ideally the same day a topic is introduced in class. Even starting two weeks before finals lets you complete three to four spaced review cycles.',
                    ],
                    [
                        'question' => 'How many new cards should I add per day?',
                        'answer' => 'For most college and senior high students, 10 to 20 new cards per day across all subjects is sustainable without creating an overwhelming review backlog.',
                    ],
                ],
            ],
            [
                'slug' => 'human-in-the-loop-ai-grading',
                'title' => 'Human-in-the-Loop AI Grading: Keeping Teachers in Charge',
                'excerpt' => 'How schools adopt AI-assisted feedback responsibly by treating drafts as suggestions, protecting academic nuance, and keeping a mandatory teacher review boundary.',
                'category' => self::CATEGORY_TEACHING,
                'readTime' => '7 min read',
                'publishedAt' => '2026-10-28',
                'updatedAt' => '2026-12-27',
                'isPillar' => false,
                'sections' => [
                    [
                        'heading' => 'Why Autonomous Grading Breaks Trust',
                        'paragraphs' => [
                            'Objective items such as multiple choice and identification are ideal for deterministic auto-grading. Essays, short explanations, and project justifications are different: two students can express the same valid insight using very different phrasing or local context.',
                            'When an automated system publishes a grade and remark directly to students with zero educator review, a single hallucinated critique undermines trust across the whole classroom. Students stop trusting the rubric, and teachers spend more time repairing confusion than they saved.',
                        ],
                    ],
                    [
                        'heading' => 'The Draft-Review-Approve Workflow',
                        'paragraphs' => [
                            'Human-in-the-loop grading uses AI to remove blank-page fatigue while keeping every final decision in the instructor’s hands. The workflow follows three disciplined steps:',
                        ],
                        'bullets' => [
                            'Draft: The assistant reads the rubric and student submission, proposing a provisional score and specific feedback grounded in the student’s exact words.',
                            'Review: The teacher compares the draft against classroom norms, edits tone or scoring, and spots misconceptions shared across the section.',
                            'Approve: Nothing reaches the student’s gradebook or notifications until the educator explicitly confirms and releases the feedback.',
                        ],
                    ],
                    [
                        'heading' => 'Writing Rubrics That Produce Consistent Drafts',
                        'paragraphs' => [
                            'AI feedback is only as clear as the criteria it evaluates. Replacing vague labels like "Good explanation" with observable checkpoints makes both human and AI grading faster and fairer.',
                        ],
                        'code' => "Vague criterion:\n  - Explains database normalization well (10 pts)\n\nObservable criterion:\n  - Defines 1NF, 2NF, and 3NF accurately (3 pts)\n  - Identifies the repeating group or partial dependency in the sample table (4 pts)\n  - Shows the resulting split tables with primary and foreign keys (3 pts)",
                        'tip' => 'Audit a random sample of 10% of approved drafts each week. Look for systematic leniency or overly strict scoring on borderline answers.',
                    ],
                    [
                        'heading' => 'Protecting Student Privacy and Auditability',
                        'paragraphs' => [
                            'Every school adopting AI assistance should enforce tenant isolation, log usage and edits, and avoid sending personally identifiable information beyond what the grading task requires. Clear audit trails allow department chairs and accreditation reviewers to see exactly who approved every score and when.',
                        ],
                    ],
                ],
                'takeaways' => [
                    'AI should draft feedback and highlight patterns—never publish grades autonomously.',
                    'Observable rubric criteria improve fairness for both teachers and learners.',
                    'Audit logs and tenant isolation are essential for institutional trust.',
                ],
                'faqs' => [
                    [
                        'question' => 'Does human-in-the-loop grading actually save time?',
                        'answer' => 'Yes. Editing a structured, rubric-aligned draft typically takes a fraction of the time required to compose detailed written feedback from scratch for 40+ students.',
                    ],
                    [
                        'question' => 'Should students know AI assisted with feedback drafting?',
                        'answer' => 'Transparency builds trust. Let students know your teaching team may use AI to help draft rubric notes while every score and final remark is reviewed and approved by their instructor.',
                    ],
                ],
            ],
            [
                'slug' => 'sql-relational-database-study-guide',
                'title' => 'SQL & Relational Database Engineering: Core Study Guide',
                'excerpt' => 'Master SELECT execution order, JOIN types, GROUP BY vs HAVING, indexing basics, and normalization (1NF–3NF) with clear examples you can practice immediately.',
                'category' => self::CATEGORY_IT,
                'readTime' => '9 min read',
                'publishedAt' => '2026-11-04',
                'updatedAt' => '2026-12-27',
                'isPillar' => false,
                'sections' => [
                    [
                        'heading' => 'Think in Logical Query Execution Order',
                        'paragraphs' => [
                            'Beginners write SQL starting with SELECT, so they are surprised when a column alias defined in SELECT cannot be referenced inside WHERE. The database engine processes clauses in a different sequence than the order you type them.',
                        ],
                        'bullets' => [
                            '1. FROM and JOIN — locate tables and combine matching rows.',
                            '2. WHERE — filter individual rows before grouping.',
                            '3. GROUP BY — collapse rows into summary buckets.',
                            '4. HAVING — filter aggregated groups after grouping.',
                            '5. SELECT — compute expressions and assign aliases.',
                            '6. ORDER BY and LIMIT — sort the final result and trim rows.',
                        ],
                    ],
                    [
                        'heading' => 'JOINs Without Guesswork',
                        'paragraphs' => [
                            'Whenever two tables share a key (such as sections.id and enrollments.section_id), choosing the right join prevents silently dropping students who have not submitted yet.',
                        ],
                        'code' => "SELECT s.name, COUNT(e.id) AS enrolled_students\nFROM sections AS s\nLEFT JOIN enrollments AS e\n  ON e.section_id = s.id\nWHERE s.is_active = 1\nGROUP BY s.id, s.name\nHAVING COUNT(e.id) >= 5\nORDER BY enrolled_students DESC;",
                        'tip' => 'Putting a filter on the right table inside WHERE turns a LEFT JOIN into an INNER JOIN because unmatched rows have NULL values. Move right-table conditions into the ON clause when you want unmatched left rows preserved.',
                    ],
                    [
                        'heading' => 'Normalization Checklist (1NF, 2NF, 3NF)',
                        'paragraphs' => [
                            'Normalization reduces duplicated data and prevents update anomalies—situations where changing a student’s email in one row leaves stale copies in five other rows.',
                        ],
                        'bullets' => [
                            'First Normal Form (1NF): Every column holds atomic values and there are no repeating column groups (like subject_1, subject_2, subject_3).',
                            'Second Normal Form (2NF): Meets 1NF and every non-key attribute depends on the entire primary key, eliminating partial dependencies in composite keys.',
                            'Third Normal Form (3NF): Meets 2NF and no non-key attribute depends on another non-key attribute (no transitive dependencies like storing department_head directly in students).',
                        ],
                    ],
                    [
                        'heading' => 'When Indexes Help—and When They Hurt',
                        'paragraphs' => [
                            'A B-tree index works like a sorted book index: it turns full table scans into logarithmic lookups for WHERE, JOIN, and ORDER BY clauses. However, every index consumes disk space and slows down INSERT, UPDATE, and DELETE operations because the database must keep the index in sync.',
                            'Index foreign keys and high-selectivity columns you filter or sort on frequently. Avoid indexing low-cardinality booleans on small tables unless measured query plans prove a benefit.',
                        ],
                    ],
                ],
                'takeaways' => [
                    'Memorize FROM → WHERE → GROUP BY → HAVING → SELECT → ORDER BY.',
                    'Use LEFT JOIN when unmatched rows (zero submissions, zero enrollments) must still appear.',
                    'Normalize to 3NF by default, then add indexes guided by real query patterns.',
                ],
                'faqs' => [
                    [
                        'question' => 'What is the difference between WHERE and HAVING?',
                        'answer' => 'WHERE filters raw rows before aggregation, while HAVING filters grouped results produced by GROUP BY and aggregate functions such as COUNT(), SUM(), or AVG().',
                    ],
                    [
                        'question' => 'Why does a composite index order matter?',
                        'answer' => 'A composite index on (workspace_id, created_at) efficiently serves queries filtering on workspace_id alone or both columns, but not queries filtering only on created_at.',
                    ],
                ],
            ],
            [
                'slug' => 'git-and-github-workflow-for-students',
                'title' => 'Git & GitHub Workflow for Student Projects (Zero Panic Guide)',
                'excerpt' => 'Stop losing work before deadlines. Learn branching, clean commits, resolving merge conflicts, and reviewing pull requests with confidence.',
                'category' => self::CATEGORY_IT,
                'readTime' => '8 min read',
                'publishedAt' => '2026-11-11',
                'updatedAt' => '2026-12-27',
                'isPillar' => false,
                'sections' => [
                    [
                        'heading' => 'The Safe Feature-Branch Loop',
                        'paragraphs' => [
                            'Most Git disasters happen when an entire team pushes straight to main right before a capstone defense. Using a short-lived branch for every feature or bug fix guarantees main stays runnable at all times.',
                        ],
                        'code' => "git checkout main\ngit pull origin main\ngit checkout -b feat/quiz-timer\n\n# Make focused edits, then check what changed\ngit status\ngit diff\ngit add -p\ngit commit -m \"feat: add countdown timer to exam view\"\ngit push -u origin feat/quiz-timer",
                    ],
                    [
                        'heading' => 'Writing Commit Messages Your Future Self Understands',
                        'paragraphs' => [
                            'Messages like "fix", "final", and "final2" make debugging painful when you need to revert a broken change. Prefixing commits with a clear verb and scope takes five extra seconds and makes git log immediately readable.',
                        ],
                        'bullets' => [
                            'feat: add CSV grade export button',
                            'fix: prevent duplicate quiz submissions on slow networks',
                            'refactor: extract score calculation into GradeService',
                            'test: cover late submission penalty edge cases',
                        ],
                    ],
                    [
                        'heading' => 'Resolving Merge Conflicts Calmly',
                        'paragraphs' => [
                            'A merge conflict simply means two people changed the same lines independently and Git refuses to guess which version is right. Open the marked file, read both blocks between <<<<<<< and >>>>>>>, combine the intended logic, remove all conflict markers, and run your tests before committing.',
                        ],
                        'tip' => 'If a merge or rebase ever feels tangled beyond recognition, run git merge --abort (or git rebase --abort) to return cleanly to the exact state you started in.',
                    ],
                ],
                'takeaways' => [
                    'Never commit directly to main on shared team projects.',
                    'Use git status and git diff before every commit so stray files stay out.',
                    'Remember --abort exists—most Git mistakes are completely reversible.',
                ],
                'faqs' => [
                    [
                        'question' => 'What is the difference between git fetch and git pull?',
                        'answer' => 'git fetch downloads remote commits without touching your working branch. git pull runs fetch and then merges (or rebases) those commits into your current branch.',
                    ],
                    [
                        'question' => 'Should I commit .env or node_modules?',
                        'answer' => 'Never. Keep secrets and generated dependency directories in .gitignore. Share a .env.example template with placeholder keys instead.',
                    ],
                ],
            ],
            [
                'slug' => 'computer-networking-tcp-ip-fundamentals',
                'title' => 'Computer Networking & TCP/IP Fundamentals Explained Simply',
                'excerpt' => 'Trace what actually happens when you open a URL in a browser—from DNS lookup and IP subnetting to the TCP 3-way handshake, TLS, and HTTP.',
                'category' => self::CATEGORY_IT,
                'readTime' => '8 min read',
                'publishedAt' => '2026-11-18',
                'updatedAt' => '2026-12-27',
                'isPillar' => false,
                'sections' => [
                    [
                        'heading' => 'The Journey of a Single HTTPS Request',
                        'paragraphs' => [
                            'Networking exams often test isolated acronyms, making it hard to see how they connect. Following one browser visit from start to finish ties the entire TCP/IP stack together in under a minute.',
                        ],
                        'bullets' => [
                            'DNS Resolution: Translates lsi.koamishin.com into a routable IP address.',
                            'TCP 3-Way Handshake: SYN → SYN-ACK → ACK establishes a reliable byte stream.',
                            'TLS Handshake: Verifies the server certificate and negotiates encrypted session keys.',
                            'HTTP Request & Response: Sends GET /blog and receives status 200 OK with HTML.',
                        ],
                    ],
                    [
                        'heading' => 'TCP vs UDP: Choosing Reliability vs Speed',
                        'paragraphs' => [
                            'TCP guarantees ordered, lossless delivery through acknowledgments and retransmissions—ideal for web pages, APIs, SSH, and file transfers. UDP sends datagrams with minimal overhead and no delivery guarantee—ideal for DNS queries, live voice calls, and real-time gaming where waiting for a lost packet is worse than skipping it.',
                        ],
                    ],
                    [
                        'heading' => 'CIDR Subnetting Without Memorizing Tables',
                        'paragraphs' => [
                            'An IPv4 address has 32 bits. A /24 prefix locks the first 24 bits for the network and leaves 8 bits for hosts: 2^8 = 256 total addresses, minus 2 reserved (network and broadcast), giving 254 usable host addresses.',
                        ],
                        'code' => "/24 -> 32 - 24 = 8 host bits -> 2^8 - 2 = 254 usable hosts\n/25 -> 32 - 25 = 7 host bits -> 2^7 - 2 = 126 usable hosts\n/26 -> 32 - 26 = 6 host bits -> 2^6 - 2 =  62 usable hosts\n/30 -> 32 - 30 = 2 host bits -> 2^2 - 2 =   2 usable hosts (point-to-point link)",
                        'tip' => 'Always verify whether a networking exam question asks for total addresses (2^h) or usable host addresses (2^h - 2).',
                    ],
                ],
                'takeaways' => [
                    'Trace DNS → TCP → TLS → HTTP to connect application and transport layers.',
                    'Choose TCP for accuracy and ordered delivery; choose UDP for low latency.',
                    'Subtract the CIDR prefix from 32 to calculate IPv4 host counts quickly.',
                ],
                'faqs' => [
                    [
                        'question' => 'Why does HTTP/3 use QUIC over UDP instead of TCP?',
                        'answer' => 'QUIC builds TLS 1.3 encryption and independent stream multiplexing directly on top of UDP, eliminating TCP head-of-line blocking when a single packet is lost.',
                    ],
                    [
                        'question' => 'What is the default port for HTTPS, HTTP, and SSH?',
                        'answer' => 'HTTPS uses port 443, HTTP uses port 80, and SSH uses port 22.',
                    ],
                ],
            ],
            [
                'slug' => 'python-automation-study-guide',
                'title' => 'Python Programming & Automation: Practical Patterns for Learners',
                'excerpt' => 'Write clean, maintainable Python scripts using comprehensions, pathlib, context managers, type hints, and structured error handling.',
                'category' => self::CATEGORY_IT,
                'readTime' => '7 min read',
                'publishedAt' => '2026-11-25',
                'updatedAt' => '2026-12-27',
                'isPillar' => false,
                'sections' => [
                    [
                        'heading' => 'Prefer pathlib Over Manual String Paths',
                        'paragraphs' => [
                            'Hardcoding backslashes or concatenating folder strings breaks the moment a teammate runs your script on macOS or Linux. Python’s built-in pathlib module handles cross-platform separators, extensions, and directory creation cleanly.',
                        ],
                        'code' => "from pathlib import Path\n\nreports_dir = Path(\"exports\")\nreports_dir.mkdir(parents=True, exist_ok=True)\n\nfor csv_file in reports_dir.glob(\"*.csv\"):\n    print(csv_file.name, csv_file.stat().st_size)",
                    ],
                    [
                        'heading' => 'Always Use Context Managers for Files and Connections',
                        'paragraphs' => [
                            'Using a with block guarantees a file descriptor or database connection is closed even if an exception fires halfway through processing. It prevents subtle resource leaks in long-running automation scripts.',
                        ],
                        'bullets' => [
                            'Specify encoding="utf-8" explicitly when reading or writing text files on Windows.',
                            'Catch specific exceptions (ValueError, FileNotFoundError) instead of a bare except clause.',
                            'Keep transformation logic inside pure functions so you can unit-test without touching disk.',
                        ],
                    ],
                    [
                        'heading' => 'Readable Comprehensions vs Loops',
                        'paragraphs' => [
                            'List and dictionary comprehensions shine for simple one-step transforms and filters. As soon as logic requires nested loops or multiple branches, a regular for loop is easier for your team to read and debug.',
                        ],
                        'tip' => 'Add type hints on function signatures (def parse_scores(rows: list[str]) -> list[int]:) to catch mismatched data shapes before you run the script.',
                    ],
                ],
                'takeaways' => [
                    'Use pathlib.Path for reliable cross-platform file automation.',
                    'Always open files with with open(..., encoding="utf-8").',
                    'Favor clarity over cleverness—use loops whenever logic gets complex.',
                ],
                'faqs' => [
                    [
                        'question' => 'When should I use a virtual environment (venv)?',
                        'answer' => 'Create a fresh venv for every project so package upgrades in one assignment never break dependencies in another.',
                    ],
                    [
                        'question' => 'What is the difference between a list and a tuple?',
                        'answer' => 'Lists are mutable (you can append, remove, or reorder items), while tuples are immutable and work well for fixed records or dictionary keys.',
                    ],
                ],
            ],
            [
                'slug' => 'designing-fair-online-exams',
                'title' => 'Designing Fair, Low-Anxiety Online Exams That Measure Mastery',
                'excerpt' => 'Practical strategies for educators: mixing question types, setting realistic time budgets, reducing technical friction, and turning results into clear feedback.',
                'category' => self::CATEGORY_TEACHING,
                'readTime' => '6 min read',
                'publishedAt' => '2026-12-03',
                'updatedAt' => '2026-12-27',
                'isPillar' => false,
                'sections' => [
                    [
                        'heading' => 'Align Questions With What You Actually Taught',
                        'paragraphs' => [
                            'Unfair exams rarely fail because the material is hard; they fail because the format tests trivia or speed instead of the core learning outcome. Map every exam part back to a specific lesson objective before setting point values.',
                        ],
                        'bullets' => [
                            'Objective checks (Multiple Choice, True/False): Confirm baseline vocabulary and recognition.',
                            'Structured reasoning (Matching, Sequencing): Verify students understand order, processes, and relationships.',
                            'Applied responses (Identification, Short Essay): Confirm learners can apply ideas in their own words.',
                        ],
                    ],
                    [
                        'heading' => 'Time Budgets That Reward Thinking Over Panic',
                        'paragraphs' => [
                            'A reliable rule of thumb is to take the exam yourself without referencing notes, then multiply your completion time by 2.5 to 3 for learners encountering the prompts for the first time. Allow autosave drafts so a brief Wi-Fi flicker never wipes out twenty minutes of careful writing.',
                        ],
                    ],
                    [
                        'heading' => 'Close the Exam With Actionable Reteach',
                        'paragraphs' => [
                            'Immediately after grading, group the three most frequently missed questions and review them for ten minutes in the next class. When students see exam mistakes directly shape the upcoming lesson, assessment feels like coaching rather than judgment.',
                        ],
                        'tip' => 'Release answers only after the exam window closes for the entire section, preventing answer sharing while preserving a transparent review opportunity.',
                    ],
                ],
                'takeaways' => [
                    'Combine objective, sequencing, and short-response items to measure real mastery.',
                    'Multiply the instructor’s solving time by 2.5x–3x and always enable draft autosave.',
                    'Review the top three missed concepts in the very next class session.',
                ],
                'faqs' => [
                    [
                        'question' => 'Should online exams randomize question order?',
                        'answer' => 'Randomizing within a part reduces casual glancing in computer labs without disrupting logical flow from easier warm-up items to harder synthesis questions.',
                    ],
                    [
                        'question' => 'How should I handle students who experience a brief disconnect?',
                        'answer' => 'Persist answers server-side as drafts on every selection so students can reconnect and resume right where they left off without losing progress.',
                    ],
                ],
            ],
            [
                'slug' => 'gamification-that-actually-builds-habits',
                'title' => 'Gamification That Builds Real Study Habits (Not Empty Points)',
                'excerpt' => 'How XP, streaks, levels, and class leaderboards motivate genuine learning when tied to meaningful effort—and how to avoid shallow point farming.',
                'category' => self::CATEGORY_STUDY,
                'readTime' => '6 min read',
                'publishedAt' => '2026-12-12',
                'updatedAt' => '2026-12-27',
                'isPillar' => false,
                'sections' => [
                    [
                        'heading' => 'Reward Consistent Effort, Not Just Top Scores',
                        'paragraphs' => [
                            'Traditional grading rewards only the final score, which leaves developing learners discouraged early in the semester. Thoughtful gamification fills the gap by acknowledging daily check-ins, completed flashcard reviews, lesson progress, and on-time submissions.',
                        ],
                    ],
                    [
                        'heading' => 'Design Seasonal Resets So Everyone Has a Fresh Shot',
                        'paragraphs' => [
                            'All-time leaderboards become uncompetitive after the first month: the same three students hold an unreachable lead while everyone else stops looking. Seasonal resets aligned with semesters or grading periods keep momentum alive for newcomers and returning learners alike.',
                        ],
                        'bullets' => [
                            'Tie XP to completed learning actions (reviews, lessons, submitted work).',
                            'Cap repeatable daily bonuses so points reflect steady habits instead of spam clicking.',
                            'Include streak-restore guardrails with escalating costs so one sick day never ruins months of motivation.',
                        ],
                    ],
                    [
                        'heading' => 'Celebrate Milestones Without Cluttering the Workspace',
                        'paragraphs' => [
                            'Quiet, tasteful feedback—a clean level-up badge, a circular streak calendar, or a verified course certificate—sustains intrinsic motivation far better than noisy pop-ups that interrupt reading or exams.',
                        ],
                        'tip' => 'Keep exams, essays, and focused reading surfaces calm and distraction-free. Surface streaks and XP celebrations on the dashboard after the work is done.',
                    ],
                ],
                'takeaways' => [
                    'Gamification works best when tied to real mastery behaviors and consistent habits.',
                    'Seasonal resets keep leaderboards fair and welcoming for new students.',
                    'Keep learning and exam surfaces distraction-free.',
                ],
                'faqs' => [
                    [
                        'question' => 'Does gamification replace grades?',
                        'answer' => 'Never. Grades measure academic mastery against a rubric. XP, streaks, and badges measure consistency and engagement to help students build the habits that improve their grades.',
                    ],
                    [
                        'question' => 'Why allow limited streak restores?',
                        'answer' => 'Research on habit tracking shows that breaking a long streak once often causes users to quit entirely. A capped, XP-priced restore rewards long-term commitment while keeping streaks meaningful.',
                    ],
                ],
            ],
        ];
    }

    /**
     * Lightweight summaries for /blog index and related-guide cards.
     *
     * @return list<array{slug: string, title: string, excerpt: string, category: string, readTime: string, publishedAt: string, updatedAt: string, isPillar: bool, url: string}>
     */
    public static function summaries(): array
    {
        return array_map(
            fn (array $article): array => [
                'slug' => $article['slug'],
                'title' => $article['title'],
                'excerpt' => $article['excerpt'],
                'category' => $article['category'],
                'readTime' => $article['readTime'],
                'publishedAt' => $article['publishedAt'],
                'updatedAt' => $article['updatedAt'],
                'isPillar' => (bool) ($article['isPillar'] ?? false),
                'url' => '/blog/'.$article['slug'],
            ],
            self::all(),
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $slug): ?array
    {
        foreach (self::all() as $article) {
            if ($article['slug'] === $slug) {
                $article['url'] = '/blog/'.$article['slug'];

                return $article;
            }
        }

        return null;
    }

    /**
     * @return list<array{slug: string, title: string, excerpt: string, category: string, readTime: string, publishedAt: string, updatedAt: string, isPillar: bool, url: string}>
     */
    public static function related(string $slug, int $limit = 3): array
    {
        $others = array_values(array_filter(
            self::summaries(),
            fn (array $article): bool => $article['slug'] !== $slug,
        ));

        return array_slice($others, 0, $limit);
    }
}
