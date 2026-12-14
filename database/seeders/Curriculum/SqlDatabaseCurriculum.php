<?php

namespace Database\Seeders\Curriculum;

class SqlDatabaseCurriculum extends CourseCurriculum
{
    public function course(): array
    {
        return [
            'name' => 'SQL & Relational Database Engineering',
            'description' => 'Model, query, secure, and operate relational databases. Start with the relational model and ER design, then master joins, aggregation, windows, indexes, transactions, and recovery.',
            'module_title' => 'Relational Database Engineering',
            'module_description' => 'Twelve lessons from relational modelling and SQL fundamentals through indexes, transactions, and production operations.',
            'learner_badge_name' => 'SQL & Database Practitioner',
            'learner_badge_description' => 'Completed all 12 lessons in SQL & Relational Database Engineering.',
        ];
    }

    public function categories(): array
    {
        return [
            [
                'name' => 'Relational Modelling',
                'slug' => 'relational-modelling',
                'description' => 'Entities, relationships, keys, and schema design.',
                'sort_order' => 1,
            ],
            [
                'name' => 'SQL Querying',
                'slug' => 'sql-querying',
                'description' => 'Filtering, joins, aggregation, subqueries, and window functions.',
                'sort_order' => 2,
            ],
            [
                'name' => 'Indexes & Performance',
                'slug' => 'database-performance',
                'description' => 'Query plans, indexing strategies, and read-path tuning.',
                'sort_order' => 3,
            ],
            [
                'name' => 'Transactions & Operations',
                'slug' => 'database-operations',
                'description' => 'Concurrency, migrations, backups, and secure operations.',
                'sort_order' => 4,
            ],
        ];
    }

    public function topics(): array
    {
        return [
            $this->topic(
                slug: 'relational-model-and-keys',
                title: 'Tables, Keys & Integrity',
                lessonTitle: 'The Relational Model: Tables, Keys, and Integrity Constraints',
                description: 'Why relations, keys, and constraints make relational data predictable.',
                subject: 'SQL & Databases',
                category: 'relational-modelling',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Why the relational model still wins',
                introParagraph: 'Relational databases describe data as sets of rows with named attributes. That simple idea gives you declarative queries, enforced integrity, and decades of tooling built around one stable abstraction.',
                imageSrc: '/images/lessons/sql-databases/relational-model.svg',
                imageAlt: 'Diagram connecting relations, primary keys, foreign keys, and constraints',
                imageCaption: 'Relations define the data, keys define identity, and constraints protect both.',
                sections: [
                    [
                        'heading' => 'Relations, tuples, and attributes',
                        'body' => 'A table is a relation: rows are tuples and columns are attributes. Relational theory treats rows as an unordered set, so a table needs a declared key before anything can reliably identify a row. NULL marks a value that is missing or unknown rather than zero or an empty string.',
                        'bullets' => ['A relation has a heading (columns) and a body (rows).', 'Duplicate rows have no meaning without a key.', 'NULL follows three-valued logic: true, false, or unknown.'],
                    ],
                    [
                        'heading' => 'Keys define identity',
                        'body' => 'A primary key is a minimal set of columns that is unique and never null. Natural keys use real-world values such as an email address; surrogate keys use generated identifiers such as an auto-increment integer or UUID. Whichever you choose, foreign keys point at a primary or unique key so relationships cannot dangle.',
                    ],
                    [
                        'heading' => 'Constraints encode business rules',
                        'body' => 'Declare NOT NULL, UNIQUE, CHECK, and FOREIGN KEY rules in the schema instead of relying on every application path to remember them. Referential actions decide what happens on delete or update: RESTRICT blocks the change, CASCADE removes dependent rows, and SET NULL preserves the child while clearing the link.',
                    ],
                ],
                callout: 'A schema without keys is a spreadsheet with extra steps — convenient today, corrupt tomorrow.',
                objectives: ['Explain relations, tuples, attributes, and NULL semantics', 'Choose between natural and surrogate primary keys', 'Enforce integrity with FOREIGN KEY, CHECK, and NOT NULL constraints'],
                takeaways: ['Relations are sets of rows; keys give those rows identity.', 'Foreign keys protect relationships at the database boundary.', 'Constraints are executable business rules, not documentation.'],
                basicPairs: [
                    ['What makes a primary key different from a unique index?', 'A primary key is the table\'s chosen row identity: unique and NOT NULL. A unique index also enforces uniqueness but may allow NULLs and does not define the relationship target by itself.'],
                    ['When is a surrogate key a better choice than a natural key?', 'When the natural value can change, is long, or is sensitive. Surrogate keys keep joins stable while the business value evolves.'],
                    ['What does a foreign key guarantee?', 'Every non-null value in the child column matches a row in the parent table, preventing orphaned relationships.'],
                    ['What does NULL represent?', 'An unknown or absent value. It is not zero, an empty string, or false, and comparisons with NULL yield unknown.'],
                ],
                mcq: [
                    'front' => 'Which constraint prevents a child row from referencing a missing parent?',
                    'correct' => 'FOREIGN KEY',
                    'distractors' => ['CHECK', 'DEFAULT'],
                    'explanation' => 'A foreign key enforces referential integrity between the child and parent tables.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the rows and keys before you design', '10,000 orders with 5 lines each → 50,000 child rows', 'An index on the foreign key keeps the join cheap'],
                    steps: [
                        'List the entities and their business keys.',
                        'Choose a primary key that never changes.',
                        'Add a foreign key for every relationship.',
                        'Test a delete that would orphan a child row.',
                    ],
                    pair: [
                        'avoid' => 'A natural key such as an email address used as the primary key.',
                        'prefer' => 'A stable surrogate key with the email kept as a unique column.',
                    ],
                    tip: 'A foreign key costs one index and prevents most orphan rows.',
                    glossary: [
                        'Primary key' => 'The column or columns that identify one row.',
                        'Foreign key' => 'A column that must match a key in another table.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'entity-relationship-modelling',
                title: 'ER Modelling to Schema',
                lessonTitle: 'Entity–Relationship Modelling: From Requirements to Schema',
                description: 'Turn user stories into entities, relationships, and a schema you can defend.',
                subject: 'SQL & Databases',
                category: 'relational-modelling',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Design the schema before you type CREATE TABLE',
                introParagraph: 'A good schema starts before SQL. Entity–relationship modelling gives stakeholders a readable picture of the domain, then gives developers a mechanical path to tables.',
                imageSrc: '/images/lessons/sql-databases/entity-relationship.svg',
                imageAlt: 'Diagram showing entities, relationships, cardinality, and physical tables',
                imageCaption: 'An ERD is useful only when it can be translated into keys without guesswork.',
                sections: [
                    [
                        'heading' => 'Entities, attributes, and identifiers',
                        'body' => 'An entity is a noun the business cares about: customer, order, invoice. List its attributes, mark the ones that identify it, and remove values you can derive from other columns. A candidate key is any minimal unique identifier; the primary key is the one you choose to represent the entity.',
                    ],
                    [
                        'heading' => 'Relationships and cardinality',
                        'body' => 'State whether each relationship is one-to-one, one-to-many, or many-to-many, and whether both sides are mandatory. Many-to-many relationships become junction tables with a composite primary key and two foreign keys. Name relationships with verbs so the diagram reads like a sentence.',
                    ],
                    [
                        'heading' => 'From ERD to physical schema',
                        'body' => 'Each entity becomes a table, each one-to-many relationship becomes a foreign key on the child side, and each many-to-many relationship becomes a junction table. Apply naming conventions, add timestamps, and test the design against the queries the application will actually run.',
                    ],
                ],
                callout: 'If a many-to-many relationship has no junction table, the database will eventually invent one — badly.',
                objectives: ['Identify entities, attributes, and candidate keys from requirements', 'Model one-to-many and many-to-many relationships correctly', 'Translate an ERD into a normalized physical schema'],
                takeaways: ['Entities, relationships, and cardinality are the three decisions that drive schema shape.', 'Junction tables turn many-to-many relationships into clean relational data.', 'Validate a schema against real queries before writing migrations.'],
                basicPairs: [
                    ['What is a weak entity?', 'An entity whose identity depends on another entity. Its table includes the parent\'s primary key in its own composite key.'],
                    ['How is a many-to-many relationship implemented?', 'With a junction table that holds foreign keys to both entities, usually with a composite primary key.'],
                    ['On which side does the foreign key live in a one-to-many relationship?', 'On the many side — the child table stores the parent\'s primary key.'],
                    ['Why convert an ERD to tables before coding?', 'To expose missing keys and awkward relationships while changes are still cheap, not after migrations and data exist.'],
                ],
                mcq: [
                    'front' => 'How is a many-to-many relationship implemented in a relational schema?',
                    'correct' => 'A junction table with foreign keys to both entities',
                    'distractors' => ['A foreign key on either table pointing at the other side', 'A comma-separated column'],
                    'explanation' => 'A junction table represents each pairing as a row, preserving referential integrity on both sides.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Sketch the model before you write SQL', '12 tables with 3 many-to-many links → 3 junction tables', 'Each relationship becomes one line in the diagram'],
                    steps: [
                        'Collect the nouns and the verbs from the requirements.',
                        'Draw the entities and mark each cardinality.',
                        'Resolve each many-to-many link with a junction table.',
                        'Read the sketch back to the person who asked.',
                    ],
                    pair: [
                        'avoid' => 'A many-to-many link stored in one text column.',
                        'prefer' => 'A junction table with one row per pairing.',
                    ],
                    tip: 'If a fact depends on two entities at once, it belongs in the table that joins them.',
                    glossary: [
                        'Cardinality' => 'How many rows on one side relate to one row on the other.',
                        'Junction table' => 'A table that stores one row for each many-to-many pairing.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'normalisation-and-schema-design',
                title: 'Normalisation & Schema Design',
                lessonTitle: 'Normalisation: 1NF, 2NF, 3NF, and BCNF',
                description: 'Remove redundancy and update anomalies without over-normalising.',
                subject: 'SQL & Databases',
                category: 'relational-modelling',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Normalisation is risk management',
                introParagraph: 'Redundant data is not just wasted space. It creates three ways for a database to contradict itself: bad inserts, inconsistent updates, and accidental deletions.',
                imageSrc: '/images/lessons/sql-databases/normalisation.svg',
                imageAlt: 'Four-stage diagram from unnormalized data through 1NF, 2NF, and 3NF',
                imageCaption: 'Each normal form removes a specific class of dependency and anomaly.',
                sections: [
                    [
                        'heading' => 'The anomalies normalisation prevents',
                        'body' => 'An insert anomaly stores unrelated facts together, so you cannot add one without the other. An update anomaly leaves the same value in several rows, so one change can make them disagree. A delete anomaly removes a fact you still need because it was bundled with a row you wanted to remove.',
                    ],
                    [
                        'heading' => 'First, second, and third normal form',
                        'body' => '1NF requires atomic values and no repeating groups. 2NF removes partial dependencies on part of a composite key. 3NF removes transitive dependencies, where a non-key column depends on another non-key column. Each step keeps the schema focused on one fact per row.',
                    ],
                    [
                        'heading' => 'BCNF and deliberate denormalisation',
                        'body' => 'Boyce–Codd normal form requires every determinant to be a candidate key, closing edge cases that 3NF allows. Denormalise only for measured read pressure, and document the source of truth plus the process that keeps copies consistent. Denormalisation is a performance decision, not a design shortcut.',
                    ],
                ],
                callout: 'Normalise until it hurts, then denormalise with evidence and a repair plan.',
                objectives: ['Recognise insert, update, and delete anomalies', 'Apply 1NF, 2NF, 3NF, and BCNF tests to a schema', 'Decide when controlled denormalisation is justified'],
                takeaways: ['Normal forms remove specific dependency problems, one at a time.', '3NF handles most application schemas; BCNF closes remaining edge cases.', 'Denormalisation without a consistency plan trades one bug for another.'],
                basicPairs: [
                    ['What does 1NF require?', 'Atomic column values and no repeating groups or nested tables in a single column.'],
                    ['What does 2NF remove?', 'Partial dependencies: non-key columns that depend on only part of a composite primary key.'],
                    ['What does 3NF remove?', 'Transitive dependencies: non-key columns that depend on another non-key column instead of the key.'],
                    ['When is denormalisation acceptable?', 'When a measured read bottleneck justifies it and the duplicated data has an explicit source of truth and refresh strategy.'],
                ],
                mcq: [
                    'front' => 'A non-key column that depends on another non-key column violates which normal form?',
                    'correct' => 'Third normal form (3NF)',
                    'distractors' => ['First normal form (1NF)', 'Second normal form (2NF)'],
                    'explanation' => 'That is a transitive dependency, which 3NF removes.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Check the keys before you split a table', '1,000 orders with a copied customer city → 1,000 rows to update', 'A normalised schema keeps the city in one row'],
                    steps: [
                        'Write every attribute and what it depends on.',
                        'Remove repeating groups for first normal form.',
                        'Remove partial keys for second normal form.',
                        'Remove transitive dependencies for third normal form.',
                    ],
                    pair: [
                        'avoid' => 'A city name stored in the order row as well as the customer row.',
                        'prefer' => 'A city id stored once and joined when needed.',
                    ],
                    tip: 'If you must update the same value in many rows, the schema is too flat.',
                    glossary: [
                        'Normalisation' => 'Organising columns so each fact is stored once.',
                        'Transitive dependency' => 'A non-key column that depends on another non-key column.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'sql-filtering-and-sorting',
                title: 'Filtering & Sorting Rows',
                lessonTitle: 'Filtering, Sorting, and NULL Semantics in SQL',
                description: 'Write precise WHERE clauses and deterministic ORDER BY queries.',
                subject: 'SQL & Databases',
                category: 'sql-querying',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'The query starts with the right rows',
                introParagraph: 'Most incorrect reports are not caused by joins or aggregates. They come from a filter that quietly included the wrong rows, or a sort that produced a different order on every run.',
                imageSrc: '/images/lessons/sql-databases/filtering-sorting.svg',
                imageAlt: 'Diagram of SQL filtering predicates, sort keys, and NULL handling',
                imageCaption: 'Filtering selects the set; ordering makes the result reproducible.',
                sections: [
                    [
                        'heading' => 'Predicates that do what you mean',
                        'body' => 'Use <code>BETWEEN</code> only for inclusive ranges, <code>IN</code> for a known list, and <code>LIKE</code> for patterns. Test boundary values explicitly. A predicate wrapped around a column, such as <code>LOWER(email) = ?</code>, can prevent the database from using a normal index.',
                    ],
                    [
                        'heading' => 'Deterministic ordering and pagination',
                        'body' => 'A single <code>ORDER BY created_at</code> is not stable when timestamps tie. Add a unique column as a tie-breaker. For large result sets, keyset pagination (<code>WHERE (created_at, id) &lt; (?, ?)</code>) stays fast while <code>OFFSET</code> gets slower on every page.',
                    ],
                    [
                        'heading' => 'NULL three-valued logic',
                        'body' => 'Comparisons with NULL return unknown, not true or false, so <code>email = NULL</code> matches nothing. Use <code>IS NULL</code> to test absence and <code>COALESCE</code> to supply a display default. Beware <code>NOT IN</code> with a list that contains NULL: the whole predicate becomes unknown.',
                    ],
                ],
                callout: 'ORDER BY without a unique tie-breaker is a request for random pagination.',
                objectives: ['Choose the right predicate for a filtering requirement', 'Produce deterministic ordering for reports and pagination', 'Handle NULL correctly in filters and comparisons'],
                takeaways: ['Predicates should describe the desired rows, not a clever expression around the column.', 'Add a unique tie-breaker to every production ORDER BY.', 'NULL is unknown, so use IS NULL and avoid NOT IN with nullable lists.'],
                basicPairs: [
                    ['Why does email = NULL return no rows?', 'Because NULL represents an unknown value, and equality with unknown evaluates to unknown rather than true.'],
                    ['Why add a unique column to ORDER BY?', 'To make the order deterministic when the primary sort key has ties, especially for pagination.'],
                    ['When is keyset pagination better than OFFSET?', 'For large or frequently changing result sets, because keyset pagination seeks from a known position instead of discarding rows.'],
                    ['What is a sargable predicate?', 'A predicate the optimizer can satisfy with an index seek, typically by avoiding functions and calculations on the indexed column.'],
                ],
                mcq: [
                    'front' => 'Which predicate correctly finds rows where the email column is missing?',
                    'correct' => 'email IS NULL',
                    'distractors' => ['email = NULL', 'email &lt;&gt; NULL'],
                    'explanation' => 'IS NULL tests for absence; equality comparisons with NULL evaluate to unknown.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the rows the filter keeps', '1,000,000 orders with 2% from one month → 20,000 rows', 'An index on the date column reads just those rows'],
                    steps: [
                        'Write the filter on the column you also index.',
                        'Check the row count before and after the filter.',
                        'Sort last, after the filter has cut the rows.',
                        'Test the query with a NULL value in the column.',
                    ],
                    pair: [
                        'avoid' => 'A comparison with NULL written as = NULL.',
                        'prefer' => 'IS NULL written for the check you mean.',
                    ],
                    tip: 'A filter on a function result usually skips the index on that column.',
                    glossary: [
                        'Predicate' => 'The condition that decides which rows a query returns.',
                        'NULL' => 'A marker for a missing value, not zero and not an empty string.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'sql-joins-in-depth',
                title: 'Joins Without Surprises',
                lessonTitle: 'Mastering SQL Joins: Inner, Outer, Self, and Anti-Joins',
                description: 'Combine tables without losing rows, multiplying rows, or hiding mistakes.',
                subject: 'SQL & Databases',
                category: 'sql-querying',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'A join is a matching rule',
                introParagraph: 'Joins combine rows from two tables according to a condition. The difficult part is not the syntax; it is knowing which side may be missing and whether the relationship is actually one-to-one.',
                imageSrc: '/images/lessons/sql-databases/joins.svg',
                imageAlt: 'Venn and table diagrams for inner, left, self, and anti joins',
                imageCaption: 'The join type decides which unmatched rows survive.',
                sections: [
                    [
                        'heading' => 'How a join matches rows',
                        'body' => 'An inner join keeps only pairs that satisfy the ON condition. If a customer has three orders, joining customers to orders produces three rows for that customer. That multiplication is correct for order-level output but wrong for a customer count; fix the query shape, not the join with DISTINCT.',
                    ],
                    [
                        'heading' => 'Outer joins extend, they do not filter',
                        'body' => 'A left join keeps every row from the left table and fills the right side with NULLs when no match exists. Conditions in the WHERE clause can silently turn that back into an inner join; put right-side conditions in the ON clause when you need unmatched rows to survive.',
                    ],
                    [
                        'heading' => 'Self-joins and anti-joins',
                        'body' => 'Self-joins match a table to itself, which is useful for employee-manager hierarchies or comparing adjacent rows. Anti-joins find rows with no match: use <code>LEFT JOIN ... WHERE child.id IS NULL</code> or the clearer <code>NOT EXISTS</code>. Both require the correlation condition to be right.',
                    ],
                ],
                callout: 'A join does not create duplicates; a missing relationship constraint does.',
                objectives: ['Select inner, outer, self, and anti-join patterns for a requirement', 'Explain why joins can multiply rows', 'Place filters correctly for outer joins'],
                takeaways: ['Join type controls which unmatched rows are preserved.', 'Duplicate output often signals a one-to-many relationship you ignored.', 'NOT EXISTS is a readable and null-safe anti-join.'],
                basicPairs: [
                    ['What is the difference between INNER JOIN and LEFT JOIN?', 'INNER keeps only matching pairs; LEFT keeps every left row and fills unmatched right columns with NULL.'],
                    ['Why did filtering the right table in WHERE turn my LEFT JOIN into an inner join?', 'The WHERE predicate rejects the NULL-filled rows produced for unmatched left rows. Move the condition into the ON clause.'],
                    ['How do you find parents with no children?', 'Use an anti-join: LEFT JOIN children and filter for a NULL child key, or use NOT EXISTS with a correlated subquery.'],
                    ['Why can an inner join increase the row count?', 'When the join key is not unique on one side, each matching parent row pairs with multiple child rows.'],
                ],
                mcq: [
                    'front' => 'You need customers with no orders. Which pattern is safest?',
                    'correct' => 'NOT EXISTS (or LEFT JOIN with a NULL child check)',
                    'distractors' => ['INNER JOIN orders and return every matching row', 'CROSS JOIN orders'],
                    'explanation' => 'An anti-join returns parent rows that have no matching child rows.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the output rows before you join', '1,000 orders joined to 50,000 lines → 50,000 rows', 'A missing join condition multiplies the count'],
                    steps: [
                        'Name the key that links the two tables.',
                        'Start with an inner join and check the row count.',
                        'Use a left join only when unmatched rows must stay.',
                        'Use an anti-join to find rows with no match.',
                    ],
                    pair: [
                        'avoid' => 'A join with the key condition left out of the ON clause.',
                        'prefer' => 'A join with the key compared in the ON clause.',
                    ],
                    tip: 'If the joined count is larger than both inputs, the key is not unique.',
                    glossary: [
                        'Inner join' => 'Only the rows that match in both tables.',
                        'Anti-join' => 'Rows in one table that have no match in the other.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'sql-aggregation-and-grouping',
                title: 'Grouping & Aggregates',
                lessonTitle: 'Aggregation: GROUP BY, HAVING, and Conditional Summaries',
                description: 'Summarise rows without losing the detail that matters.',
                subject: 'SQL & Databases',
                category: 'sql-querying',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'From many rows to one answer',
                introParagraph: 'Aggregation is how SQL turns detail into meaning: revenue per month, tickets per agent, average response time per queue. The mechanics are simple until NULLs and grouping rules enter the picture.',
                imageSrc: '/images/lessons/sql-databases/aggregation.svg',
                imageAlt: 'Diagram of grouping rows into aggregates, HAVING filters, and conditional sums',
                imageCaption: 'WHERE filters rows before grouping; HAVING filters the groups themselves.',
                sections: [
                    [
                        'heading' => 'Aggregates collapse rows',
                        'body' => '<code>COUNT(*)</code> counts rows, while <code>COUNT(column)</code> counts only non-null values. <code>SUM</code> and <code>AVG</code> ignore NULLs, which can change the denominator. Every non-aggregated column in the SELECT list must be functionally dependent on the grouping columns.',
                    ],
                    [
                        'heading' => 'WHERE filters rows, HAVING filters groups',
                        'body' => 'SQL evaluates FROM and WHERE first, then GROUP BY, then HAVING, then SELECT and ORDER BY. A condition on individual rows belongs in WHERE, where it reduces work early. HAVING is for aggregate conditions such as <code>COUNT(*) &gt; 10</code> or <code>SUM(total) &gt; 5000</code>.',
                    ],
                    [
                        'heading' => 'Conditional and grouped summaries',
                        'body' => 'Use <code>CASE WHEN</code> inside an aggregate to build conditional counts and sums. <code>FILTER (WHERE ...)</code> expresses the same idea more clearly on databases that support it. <code>ROLLUP</code> and <code>GROUPING SETS</code> add subtotal rows without a second query.',
                    ],
                ],
                callout: 'COUNT(*) counts rows; COUNT(column) counts known values. Pick deliberately.',
                objectives: ['Write GROUP BY queries that return valid aggregates', 'Distinguish WHERE from HAVING', 'Build conditional summaries with CASE and FILTER'],
                takeaways: ['Aggregates ignore NULLs unless you count rows.', 'Filter rows in WHERE and groups in HAVING.', 'Conditional aggregation turns one scan into several useful metrics.'],
                basicPairs: [
                    ['What is the difference between COUNT(*) and COUNT(column)?', 'COUNT(*) counts every row; COUNT(column) counts only rows where that column is not NULL.'],
                    ['Which clause filters groups after aggregation?', 'HAVING. WHERE filters individual rows before grouping.'],
                    ['How do you calculate two conditional totals in one query?', 'Use SUM(CASE WHEN condition THEN value ELSE 0 END) for each metric, or FILTER on engines that support it.'],
                    ['Why does AVG differ from SUM/COUNT(*)?', 'AVG ignores NULL values in its denominator, while SUM/COUNT(*) treats missing values as rows with no contribution.'],
                ],
                mcq: [
                    'front' => 'Which clause filters groups after aggregation?',
                    'correct' => 'HAVING',
                    'distractors' => ['WHERE', 'ORDER BY'],
                    'explanation' => 'HAVING receives grouped results, while WHERE runs before grouping.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the group count before you aggregate', '1,000,000 rows grouped by 12 months → 12 output rows', 'Grouped by user instead → up to 1,000,000 rows'],
                    steps: [
                        'Choose the grouping column and the measure.',
                        'Filter rows with WHERE before the grouping.',
                        'Filter groups with HAVING after the grouping.',
                        'Name every aggregate output column.',
                    ],
                    pair: [
                        'avoid' => 'A group filter written in the WHERE clause.',
                        'prefer' => 'The group filter written with HAVING.',
                    ],
                    tip: 'COUNT(*) counts rows; COUNT(column) skips NULL values.',
                    glossary: [
                        'Aggregate' => 'A value computed from a group of rows, such as a sum.',
                        'Group' => 'The rows that share the same value in the grouping columns.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'subqueries-and-ctes',
                title: 'Subqueries & CTEs',
                lessonTitle: 'Subqueries, Common Table Expressions, and Recursive Queries',
                description: 'Break complex questions into readable, correct query steps.',
                subject: 'SQL & Databases',
                category: 'sql-querying',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Name the steps instead of nesting them',
                introParagraph: 'Complex SQL becomes maintainable when each step has a name. Subqueries and common table expressions let you express a calculation once, then build on it without repeating the same joins.',
                imageSrc: '/images/lessons/sql-databases/subqueries-ctes.svg',
                imageAlt: 'Diagram of scalar, correlated, and common table expression query shapes',
                imageCaption: 'A CTE is a named query step; recursion lets one step refer to itself.',
                sections: [
                    [
                        'heading' => 'Scalar, list, and correlated subqueries',
                        'body' => 'A scalar subquery returns one value; a list subquery feeds <code>IN</code>; a correlated subquery references the outer row and is evaluated per row. Prefer <code>EXISTS</code> over <code>IN</code> when the subquery is large or the compared column is nullable.',
                    ],
                    [
                        'heading' => 'CTEs make complex queries readable',
                        'body' => 'A <code>WITH</code> clause names an intermediate result and lets later steps reference it. Chain several CTEs to mirror how you reason about the problem: filter, enrich, aggregate, rank. A CTE does not guarantee materialization, so check the plan instead of assuming it is a performance fix.',
                    ],
                    [
                        'heading' => 'Recursion for hierarchies',
                        'body' => 'A recursive CTE has an anchor member and a recursive member joined back to the CTE, combined with <code>UNION ALL</code>. Use it for org charts, category trees, and graph walks. Always include a depth limit or cycle guard so bad data cannot run forever.',
                    ],
                ],
                callout: 'A CTE is a name for a query, not a promise of speed.',
                objectives: ['Choose between scalar, list, and correlated subqueries', 'Refactor nested queries into readable CTEs', 'Write a recursive CTE with a cycle guard'],
                takeaways: ['EXISTS is the reliable semi-join for nullable or large subqueries.', 'CTEs improve readability and allow step-by-step composition.', 'Recursive queries need an anchor, a recursive step, and a stop condition.'],
                basicPairs: [
                    ['When is EXISTS better than IN?', 'When the subquery is large or the compared column can be NULL. EXISTS stops at the first match and uses two-valued logic.'],
                    ['Does a CTE always run once and cache its result?', 'No. Many engines inline CTEs; materialization depends on the database, version, and planner.'],
                    ['What are the two required parts of a recursive CTE?', 'An anchor query that starts the result and a recursive query that references the CTE itself, joined with UNION ALL.'],
                    ['How do you prevent an infinite recursive query?', 'Add a depth or path column and stop when the limit is reached, or use the database\'s cycle-detection support.'],
                ],
                mcq: [
                    'front' => 'Which subquery form stops at the first matching row and handles NULLs safely?',
                    'correct' => 'EXISTS',
                    'distractors' => ['IN', '= (SELECT ...)'],
                    'explanation' => 'EXISTS is a semi-join predicate that returns true when a matching row exists, without comparing NULLs.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the rows each subquery touches', '1,000,000 orders with one subquery per row → 1,000,000 lookups', 'A join or a CTE computes the set once'],
                    steps: [
                        'Write the inner query and run it alone.',
                        'Name each CTE for the set it holds.',
                        'Prefer EXISTS when only presence matters.',
                        'Check the plan for a repeated scan.',
                    ],
                    pair: [
                        'avoid' => 'A correlated subquery run once per outer row without need.',
                        'prefer' => 'A join or a CTE that computes the set once.',
                    ],
                    tip: 'A well-named CTE can replace three levels of nested query.',
                    glossary: [
                        'CTE' => 'A named query that the main statement can use more than once.',
                        'Correlated subquery' => 'A subquery that reads a column from the outer query.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'window-functions',
                title: 'Window Functions',
                lessonTitle: 'Window Functions: Ranking, Running Totals, and Moving Averages',
                description: 'Add analytical calculations without collapsing your detail rows.',
                subject: 'SQL & Databases',
                category: 'sql-querying',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Keep the row, add the context',
                introParagraph: 'Grouping destroys detail. Window functions keep every row while giving each one access to a related set: rank within a department, running revenue, or the previous event timestamp.',
                imageSrc: '/images/lessons/sql-databases/window-functions.svg',
                imageAlt: 'Diagram of partitioning, ordering, and frames in SQL window functions',
                imageCaption: 'PARTITION BY defines the window; ORDER BY and the frame define what each row sees.',
                sections: [
                    [
                        'heading' => 'Windows without collapsing rows',
                        'body' => 'The <code>OVER</code> clause defines a window. <code>PARTITION BY</code> restarts the calculation for each group, and <code>ORDER BY</code> inside the window determines the sequence. Unlike GROUP BY, the original row survives, so you can compare the row to its window.',
                    ],
                    [
                        'heading' => 'The ranking family',
                        'body' => '<code>ROW_NUMBER</code> assigns unique positions even for ties. <code>RANK</code> leaves gaps after ties, while <code>DENSE_RANK</code> does not. Use ranking to pick the latest order per customer, but make the ordering unique enough to be deterministic.',
                    ],
                    [
                        'heading' => 'Frames, running totals, and moving averages',
                        'body' => 'The frame clause controls which rows the window sees. <code>ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW</code> produces a running total; a three-row frame produces a moving average. <code>LAG</code> and <code>LEAD</code> compare a row with its neighbours without a self-join.',
                    ],
                ],
                callout: 'GROUP BY gives one row per group; a window gives every row a view of its group.',
                objectives: ['Define windows with PARTITION BY and ORDER BY', 'Choose between ROW_NUMBER, RANK, and DENSE_RANK', 'Build running totals and moving averages with frames'],
                takeaways: ['Window functions preserve detail rows while adding aggregate context.', 'Ties change ranking results, so pick the function intentionally.', 'Frames define the exact slice of the window a row can see.'],
                basicPairs: [
                    ['Which ranking function assigns unique numbers even when values tie?', 'ROW_NUMBER, because it assigns sequential positions without sharing ranks.'],
                    ['What does PARTITION BY do?', 'It splits the window into independent groups so the calculation restarts for each group.'],
                    ['What does the default window frame include?', 'With ORDER BY, most engines default to RANGE BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW, including peers of the current row.'],
                    ['How do you compare a row with the previous row?', 'Use LAG(column) OVER (PARTITION BY ... ORDER BY ...) instead of a self-join.'],
                ],
                mcq: [
                    'front' => 'Which function assigns unique sequential numbers even when values tie?',
                    'correct' => 'ROW_NUMBER',
                    'distractors' => ['RANK', 'DENSE_RANK'],
                    'explanation' => 'ROW_NUMBER gives every row a distinct position; RANK and DENSE_RANK share positions on ties.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the partitions before you rank', '1,000,000 rows in 12 partitions → about 83,000 rows each', 'A window without PARTITION BY ranks the whole table'],
                    steps: [
                        'Choose the partition and the order.',
                        'Pick ROW_NUMBER, RANK, or DENSE_RANK by the tie rule.',
                        'Keep the frame explicit for running totals.',
                        'Filter the window result in an outer query.',
                    ],
                    pair: [
                        'avoid' => 'A window filter placed in the same WHERE clause.',
                        'prefer' => 'The window filter in an outer query or a CTE.',
                    ],
                    tip: 'ROW_NUMBER gives one row per position even when values tie.',
                    glossary: [
                        'Window function' => 'A calculation over related rows that keeps each row in place.',
                        'Frame' => 'The rows a window function reads for the current row.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'transactions-and-isolation',
                title: 'Transactions & Isolation',
                lessonTitle: 'Transactions, Isolation Levels, and Concurrency Control',
                description: 'Keep concurrent writers from corrupting each other\'s work.',
                subject: 'SQL & Databases',
                category: 'database-operations',
                estimatedMinutes: 36,
                lessonMinutes: 22,
                introHeading: 'A transaction is a correctness boundary',
                introParagraph: 'Multiple users write at the same time. Transactions package related changes so they either all happen or none do, and isolation levels decide how much of someone else\'s unfinished work a query is allowed to see.',
                imageSrc: '/images/lessons/sql-databases/transactions-isolation.svg',
                imageAlt: 'Diagram of ACID transactions, isolation levels, and deadlock retries',
                imageCaption: 'Higher isolation buys correctness with contention; design for both.',
                sections: [
                    [
                        'heading' => 'ACID and transaction boundaries',
                        'body' => 'Atomicity makes a group of statements all-or-nothing; consistency preserves declared rules; isolation controls concurrent visibility; durability survives a crash after commit. Keep transactions short, do not perform external calls inside them, and make retried writes idempotent.',
                    ],
                    [
                        'heading' => 'Isolation levels and the anomalies they allow',
                        'body' => 'Read uncommitted can expose dirty reads. Read committed prevents them but allows non-repeatable reads. Repeatable read stabilizes re-read rows but can still permit phantoms. Serializable prevents all three at the cost of more blocking and abort retries. Know what your database actually implements.',
                    ],
                    [
                        'heading' => 'Locks, deadlocks, and retries',
                        'body' => 'Writers acquire row or table locks in some order. A deadlock occurs when two transactions wait on each other; the database kills one victim. Prevent most deadlocks by updating tables in a consistent order, keeping transactions small, and retrying the aborted transaction with a bounded backoff.',
                    ],
                ],
                callout: 'A transaction is a correctness boundary, not a place to do your slowest work.',
                objectives: ['Explain ACID guarantees in practice', 'Match isolation levels to concurrency anomalies', 'Recognise and recover from deadlocks'],
                takeaways: ['Short transactions reduce lock time and contention.', 'Isolation levels are trade-offs, not a single global setting.', 'Retry aborted transactions; do not assume they will never happen.'],
                basicPairs: [
                    ['Which anomaly lets a query see different rows for the same range on a re-run?', 'A phantom read — new rows appear that satisfy the same predicate.'],
                    ['What is a dirty read?', 'Reading uncommitted data that may later be rolled back.'],
                    ['How do you reduce deadlocks?', 'Acquire locks in a consistent order, keep transactions short, and retry the deadlock victim.'],
                    ['Why avoid external API calls inside a transaction?', 'They lengthen lock hold time and turn network latency into database contention.'],
                ],
                mcq: [
                    'front' => 'Which anomaly lets a query see different rows for the same range on a re-run?',
                    'correct' => 'Phantom read',
                    'distractors' => ['Dirty read', 'Lost update'],
                    'explanation' => 'A phantom read occurs when new rows appear in a range that was read earlier in the same transaction.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the lock scope before you begin', 'One update of 10,000 rows holds row locks for the whole statement', 'A long transaction blocks writers on those rows'],
                    steps: [
                        'Keep each transaction as short as the work allows.',
                        'Take locks in one order in every code path.',
                        'Choose the lowest isolation level you can defend.',
                        'Test a retry on deadlock in the code.',
                    ],
                    pair: [
                        'avoid' => 'A transaction held open while a user thinks.',
                        'prefer' => 'A transaction that reads, writes, and commits at once.',
                    ],
                    tip: 'If two transactions touch the same rows in one order, deadlocks mostly stop.',
                    glossary: [
                        'Isolation level' => 'The amount of interference one transaction allows from others.',
                        'Deadlock' => 'A wait cycle where each transaction blocks the other.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'indexes-and-query-plans',
                title: 'Indexes & Query Plans',
                lessonTitle: 'Indexing Internals: B-Trees, Composite Indexes, and EXPLAIN',
                description: 'Make read paths fast without turning every write into a bottleneck.',
                subject: 'SQL & Databases',
                category: 'database-performance',
                estimatedMinutes: 36,
                lessonMinutes: 22,
                introHeading: 'Indexes are data structures with a budget',
                introParagraph: 'An index is a separate, ordered structure that lets the database find rows without scanning the table. It speeds reads, costs storage, and makes every insert, update, and delete do extra work.',
                imageSrc: '/images/lessons/sql-databases/indexes-query-plans.svg',
                imageAlt: 'B-tree index diagram with composite key order and query plan comparison',
                imageCaption: 'Column order in a composite index determines which queries it can serve.',
                sections: [
                    [
                        'heading' => 'How a B-tree index earns its keep',
                        'body' => 'A B-tree keeps keys sorted, so equality lookups and range scans are fast. High-selectivity columns — many distinct values — usually benefit most. A covering index includes every column a query needs, allowing an index-only scan, but wider indexes cost more to maintain.',
                    ],
                    [
                        'heading' => 'Composite indexes and column order',
                        'body' => 'A composite index is usable from its leftmost column. Put equality columns first, then the range or sort column. An index on <code>(tenant_id, created_at)</code> serves tenant filters and date ordering; an index on <code>(created_at)</code> does not serve tenant-scoped queries nearly as well. Avoid functions and leading wildcards on indexed columns.',
                    ],
                    [
                        'heading' => 'Reading query plans',
                        'body' => 'Use <code>EXPLAIN</code> to see access paths, join order, estimated rows, and sort operations; use <code>EXPLAIN ANALYZE</code> to compare estimates with reality. A sequential scan is not automatically bad on a small table. Look for large estimate errors, repeated sorts, and nested loops over big inputs.',
                    ],
                ],
                callout: 'Every index speeds some reads and slows every write. Budget them.',
                objectives: ['Explain how B-tree indexes serve equality and range queries', 'Design composite indexes in the right column order', 'Read a query plan and identify the dominant cost'],
                takeaways: ['Indexes trade write cost and storage for read speed.', 'Composite index order follows equality, then range, then sort.', 'Query plans turn guessing into measurable tuning.'],
                basicPairs: [
                    ['For WHERE tenant_id = ? AND created_at > ? ORDER BY created_at, which composite index order is best?', '(tenant_id, created_at) lets the database seek the tenant and then scan the date range in order.'],
                    ['What is a covering index?', 'An index that contains all columns a query needs, so the database can answer from the index alone.'],
                    ['Why can a leading wildcard defeat an index?', 'The B-tree is ordered from the start of the value, so a pattern like %term cannot use the index for a seek.'],
                    ['When is a sequential scan acceptable?', 'On small tables or when a large fraction of rows match, where scanning is cheaper than random index lookups.'],
                ],
                mcq: [
                    'front' => 'For WHERE tenant_id = ? AND created_at > ? ORDER BY created_at, which composite index order is best?',
                    'correct' => '(tenant_id, created_at)',
                    'distractors' => ['(created_at, tenant_id)', '(created_at)'],
                    'explanation' => 'Equality on tenant_id first, then the ordered range on created_at, supports both the filter and the sort.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the rows the index must read', '1,000,000 rows with a 3-column index → one lookup per query', 'A full scan reads all 1,000,000 rows'],
                    steps: [
                        'Read the plan before you add an index.',
                        'Put the equality column first in the index.',
                        'Add the range or sort column after it.',
                        'Measure the plan again after the change.',
                    ],
                    pair: [
                        'avoid' => 'An index on a column with only two distinct values.',
                        'prefer' => 'An index on the columns the query filters and sorts by.',
                    ],
                    tip: 'An index that starts with the tenant column serves most multi-tenant queries.',
                    glossary: [
                        'Composite index' => 'An index that holds more than one column in a fixed order.',
                        'Query plan' => 'The steps the database says it will take to run a query.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'views-procedures-and-migrations',
                title: 'Views, Procedures & Migrations',
                lessonTitle: 'Views, Stored Procedures, Triggers, and Safe Migrations',
                description: 'Package database logic without hiding behaviour or breaking deployments.',
                subject: 'SQL & Databases',
                category: 'database-operations',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Database logic should be intentional',
                introParagraph: 'Views, procedures, and triggers move logic into the database. That can reduce duplication and centralise rules, but it can also make behaviour invisible to application developers and difficult to test.',
                imageSrc: '/images/lessons/sql-databases/views-procedures-migrations.svg',
                imageAlt: 'Diagram of views, stored procedures, triggers, and expand-contract migrations',
                imageCaption: 'Choose database logic deliberately, and make every migration reversible.',
                sections: [
                    [
                        'heading' => 'Views as reusable query contracts',
                        'body' => 'A view names a query and exposes a stable column set to consumers. It can simplify reporting and restrict access to selected columns. A materialized view stores the result for faster reads but must be refreshed. Avoid layers of views on views; they obscure the real query and the plan.',
                    ],
                    [
                        'heading' => 'Procedures and triggers: power with a cost',
                        'body' => 'Stored procedures encapsulate multi-step operations near the data. Triggers run automatically on insert, update, or delete and are excellent for audit trails, but they hide side effects from application code. Prefer explicit application orchestration unless the rule must hold for every writer.',
                    ],
                    [
                        'heading' => 'Migrations that do not take the site down',
                        'body' => 'Use the expand–contract pattern: add the new column or table, deploy code that writes to both, backfill data in batches, switch reads, then remove the old structure. Long locks on large tables cause outages; know which DDL operations rewrite or lock the table in your database.',
                    ],
                ],
                callout: 'The safest migration is small, reversible, and deployed before the code that needs it.',
                objectives: ['Use views to package and constrain query access', 'Decide when procedures or triggers are justified', 'Plan schema changes with an expand–contract migration'],
                takeaways: ['Views provide a stable interface but do not store data unless materialized.', 'Triggers are best for invariant cross-cutting rules such as auditing.', 'Deploy schema changes in backward-compatible steps.'],
                basicPairs: [
                    ['What is the expand–contract pattern?', 'Add the new structure, migrate reads and writes, verify, then remove the old structure in a later deployment.'],
                    ['When is a materialized view appropriate?', 'When a stable, expensive aggregate is read frequently and slightly stale data is acceptable.'],
                    ['Why can triggers be risky?', 'They create hidden side effects that are easy to forget when debugging or testing application behaviour.'],
                    ['Why avoid long locks during a migration?', 'They block reads or writes and can take the application offline; batch backfills and online DDL reduce the impact.'],
                ],
                mcq: [
                    'front' => 'What is the expand–contract pattern?',
                    'correct' => 'Add the new structure, migrate reads/writes, then remove the old structure',
                    'distractors' => ['Drop the old column before adding the new one in production', 'Run all schema changes in one large transaction'],
                    'explanation' => 'Expanding first keeps old and new application versions working during the rollout.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the objects before you migrate', '1,000,000 rows with a new NOT NULL column → one full rewrite', 'A separate backfill keeps the table online'],
                    steps: [
                        'Add the new column as nullable first.',
                        'Backfill in batches and watch the load.',
                        'Switch the code to read and write both shapes.',
                        'Add the constraint after the backfill ends.',
                    ],
                    pair: [
                        'avoid' => 'A column added as NOT NULL with no default in one step.',
                        'prefer' => 'A nullable column, a backfill, then the constraint.',
                    ],
                    tip: 'A migration that can run twice without harm is safe to retry.',
                    glossary: [
                        'Migration' => 'A versioned change to the database schema.',
                        'Backfill' => 'Filling existing rows with the new value after the change.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'backup-recovery-and-injection-defense',
                title: 'Backups, Recovery & Injection',
                lessonTitle: 'Backups, Point-in-Time Recovery, and SQL Injection Defense',
                description: 'Protect the data when something fails — and when someone attacks.',
                subject: 'SQL & Databases',
                category: 'database-operations',
                estimatedMinutes: 36,
                lessonMinutes: 22,
                introHeading: 'Assume failure and assume attackers',
                introParagraph: 'A production database must survive disk loss, operator error, and hostile input. Backups and least privilege address availability and integrity; parameterised queries address injection.',
                imageSrc: '/images/lessons/sql-databases/backups-injection.svg',
                imageAlt: 'Diagram of backup types, point-in-time recovery, and parameterised query defense',
                imageCaption: 'Recovery is a tested process, and parameterised queries separate code from data.',
                sections: [
                    [
                        'heading' => 'Backup types and recovery objectives',
                        'body' => 'Full backups capture everything; incremental backups capture changes since the last backup; transaction logs capture every committed change. Recovery point objective (RPO) says how much data you can lose; recovery time objective (RTO) says how quickly you must recover. Test restores regularly, not just backups.',
                    ],
                    [
                        'heading' => 'Replication is not a backup',
                        'body' => 'A replica protects against some hardware failures and supports read scaling, but it also replicates corruption and accidental deletes. Point-in-time recovery uses a base backup plus logs to restore to a moment before the mistake. Keep at least one copy isolated from the primary credentials.',
                    ],
                    [
                        'heading' => 'Parameterise, constrain, and least-privilege',
                        'body' => 'SQL injection happens when user input changes query structure. Prepared statements with bound parameters keep data separate from code. Never concatenate input into SQL; allowlist identifiers such as sort columns. Give the application account only the privileges it needs, and treat error messages and WAFs as defense in depth, not primary controls.',
                    ],
                ],
                callout: 'Untested backups are rumours. Restore one before you need one.',
                objectives: ['Distinguish full, incremental, and log backups', 'Explain RPO, RTO, and point-in-time recovery', 'Prevent SQL injection with parameterised queries and least privilege'],
                takeaways: ['Backups must be restored and verified to count as protection.', 'Replicas improve availability but do not replace isolated backups.', 'Bind values, allowlist identifiers, and limit database privileges.'],
                basicPairs: [
                    ['Which defense most directly stops SQL injection from changing query structure?', 'Parameterised queries with bound values, because the database parses the statement before values are supplied.'],
                    ['What is the difference between RPO and RTO?', 'RPO is the acceptable amount of data loss; RTO is the acceptable time to restore service.'],
                    ['Why is a replica not a backup?', 'It receives the same writes and corruption, so deleting a table on the primary can delete it on the replica too.'],
                    ['What is point-in-time recovery?', 'Restoring a base backup and replaying transaction logs to a chosen moment before an incident.'],
                ],
                mcq: [
                    'front' => 'Which defense most directly stops SQL injection from changing query structure?',
                    'correct' => 'Parameterised queries with bound values',
                    'distractors' => ['Escaping quotes in application code', 'Hiding database error messages'],
                    'explanation' => 'Bound parameters are sent separately from the SQL text, so input cannot become executable structure.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the restore time before you need it', '100 GB at 100 MB/s → about 17 minutes', 'Point-in-time recovery adds a log replay'],
                    steps: [
                        'Take a full backup on a fixed schedule.',
                        'Test a restore into a separate database.',
                        'Measure how much data the restore loses.',
                        'Bind every query parameter instead of joining text.',
                    ],
                    pair: [
                        'avoid' => 'A query built by joining user text into the SQL string.',
                        'prefer' => 'A prepared statement with bound parameters.',
                    ],
                    tip: 'A backup you never restored is only a hope, not a plan.',
                    glossary: [
                        'RPO' => 'The most data the business can afford to lose.',
                        'Parameter binding' => 'Sending values apart from the SQL text so they cannot change it.',
                    ],
                ),
            ),
        ];
    }
}
