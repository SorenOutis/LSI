<?php

namespace Database\Seeders\Curriculum;

class PythonAutomationCurriculum extends CourseCurriculum
{
    public function course(): array
    {
        return [
            'name' => 'Python Programming & Automation',
            'description' => 'Learn Python from syntax to production automation: data types, control flow, functions, files, APIs, testing, packaging, and scheduled operations.',
            'module_title' => 'Python & Automation Foundations',
            'module_description' => 'Twelve lessons from first scripts to reliable automation with tests, packaging, and observability.',
            'learner_badge_name' => 'Python Automation Practitioner',
            'learner_badge_description' => 'Completed all 12 lessons in Python Programming & Automation.',
        ];
    }

    public function categories(): array
    {
        return [
            [
                'name' => 'Language Foundations',
                'slug' => 'python-foundations',
                'description' => 'Runtime, types, control flow, functions, and project setup.',
                'sort_order' => 1,
            ],
            [
                'name' => 'Data & APIs',
                'slug' => 'data-apis',
                'description' => 'Collections, files, exceptions, HTTP, and JSON.',
                'sort_order' => 2,
            ],
            [
                'name' => 'Automation & Reliability',
                'slug' => 'automation-reliability',
                'description' => 'File operations, subprocesses, scheduling, and packaging.',
                'sort_order' => 3,
            ],
            [
                'name' => 'Engineering Practice',
                'slug' => 'python-engineering',
                'description' => 'Modules, objects, testing, and static quality.',
                'sort_order' => 4,
            ],
        ];
    }

    public function topics(): array
    {
        return [
            $this->topic(
                slug: 'python-runtime-and-tooling',
                title: 'Python, Interpreters & Tooling',
                lessonTitle: 'How Python Runs: Interpreters, Virtual Environments, and Tooling',
                description: 'Set up a Python project that is reproducible from the first command.',
                subject: 'Python',
                category: 'python-foundations',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'A reproducible environment is the first feature',
                introParagraph: 'Python is both a language and an ecosystem. Understanding the interpreter, environments, and dependency files prevents the classic works-on-my-machine failure.',
                imageSrc: '/images/lessons/python-automation/python-runtime.svg',
                imageAlt: 'Diagram of the Python interpreter, virtual environment, dependencies, and project tooling',
                imageCaption: 'Pin the interpreter and dependencies so every machine runs the same code.',
                sections: [
                    [
                        'heading' => 'From source to bytecode',
                        'body' => 'CPython compiles source files to bytecode and runs it on a virtual machine. Imports execute module code once and cache the result. The global interpreter lock means one CPython process runs one thread of Python bytecode at a time, so CPU-bound work needs multiprocessing rather than more threads.',
                    ],
                    [
                        'heading' => 'Virtual environments and dependencies',
                        'body' => 'A virtual environment isolates installed packages from the system interpreter. Create one per project, activate it, and record direct dependencies in <code>pyproject.toml</code> or a requirements file. Pin application dependencies for reproducibility and use lock files where the tool supports them.',
                    ],
                    [
                        'heading' => 'Project layout and quality tools',
                        'body' => 'Keep source in a package directory with a clear entry point, tests beside the package, and configuration at the root. Ruff handles linting and formatting, pytest runs tests, and mypy checks type hints. Run these tools locally and in continuous integration so style never becomes a review topic.',
                    ],
                ],
                callout: 'If the setup needs a wiki page, it is not reproducible.',
                objectives: ['Explain how CPython executes a program', 'Create isolated environments and pin dependencies', 'Lay out a Python project with linting, typing, and tests'],
                takeaways: ['Bytecode and imports explain many runtime surprises.', 'Virtual environments isolate packages, not the operating system.', 'Quality tools belong in automation, not in reviewer patience.'],
                basicPairs: [
                    ['What does a virtual environment isolate?', 'Installed Python packages and scripts for one project; it does not isolate the operating system or interpreter binary.'],
                    ['Why does the GIL matter for performance?', 'It limits one CPython process to executing one thread of Python bytecode at a time, so CPU-bound work needs processes or native extensions.'],
                    ['What belongs in pyproject.toml?', 'Project metadata, build configuration, dependencies, and tool settings such as Ruff and pytest.'],
                    ['Why use a lock file?', 'It records exact resolved versions so installs are reproducible across machines and over time.'],
                ],
                mcq: [
                    'front' => 'What does a virtual environment isolate?',
                    'correct' => 'Installed packages for one project',
                    'distractors' => ['The operating system kernel', 'Network traffic'],
                    'explanation' => 'Virtual environments give each project its own package set and interpreter path.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the interpreters before you install a package', '3 projects with one global install → 3 conflicting versions', '1 virtual environment per project → 0 conflicts'],
                    steps: [
                        'Check the interpreter version the project needs.',
                        'Create a virtual environment for the project.',
                        'Pin the packages the code imports.',
                        'Run the script inside that environment.',
                    ],
                    pair: [
                        'avoid' => 'A package installed into the system interpreter for one script.',
                        'prefer' => 'A project virtual environment with pinned packages.',
                    ],
                    tip: 'If two projects need different versions of one package, you need two environments.',
                    glossary: [
                        'Virtual environment' => 'A private folder of packages for one project.',
                        'Interpreter' => 'The program that reads and runs Python code.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'types-and-variables',
                title: 'Values, Types & Variables',
                lessonTitle: 'Values, Types, and Variables in Python',
                description: 'Use Python\'s data model without hidden surprises.',
                subject: 'Python',
                category: 'python-foundations',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Names point at objects',
                introParagraph: 'Python variables are names bound to objects, not boxes that contain values. The difference explains aliasing, mutability, and why two names can appear to change together.',
                imageSrc: '/images/lessons/python-automation/types-and-variables.svg',
                imageAlt: 'Diagram of names, objects, mutability, and type conversion',
                imageCaption: 'Assignment binds a name to an object; mutation changes the shared object.',
                sections: [
                    [
                        'heading' => 'Dynamic typing with strong types',
                        'body' => 'Python checks types at runtime. A name can be rebound to another type, but operations are not silently coerced: adding a string and an integer raises an error. Use explicit conversions such as <code>int()</code> and <code>str()</code>, and expect validation at boundaries where external data enters.',
                    ],
                    [
                        'heading' => 'Mutability and aliasing',
                        'body' => 'Lists, dictionaries, and sets are mutable; strings, tuples, and numbers are immutable. Assigning one list to another name copies the reference, not the contents. Use <code>copy()</code> for a shallow copy and <code>copy.deepcopy()</code> for nested structures. Default mutable arguments are shared across calls and should be avoided.',
                    ],
                    [
                        'heading' => 'Strings, None, and truthiness',
                        'body' => 'Strings support slicing, formatting, and a large method set. Use f-strings for readable interpolation. <code>None</code> means absence of a value; compare with <code>is None</code>, not equality. Empty containers, zero, and empty strings are falsy, so be explicit when zero is a valid value.',
                    ],
                ],
                callout: 'Assignment never copies an object; it only binds another name.',
                objectives: ['Distinguish names, objects, and types', 'Explain mutable versus immutable values and aliasing', 'Handle strings, None, and truthiness deliberately'],
                takeaways: ['Python is dynamically typed but strongly typed at operations.', 'Mutable defaults and shared references cause subtle bugs.', 'Use explicit comparisons when falsy values are legitimate data.'],
                basicPairs: [
                    ['Why is a mutable default argument dangerous?', 'The default object is created once at function definition and shared across calls, so mutations persist unexpectedly.'],
                    ['What is the difference between a shallow copy and a deep copy?', 'A shallow copy duplicates the outer container but shares nested objects; a deep copy recursively duplicates nested objects.'],
                    ['How should you check for None?', 'With \'is None\' or \'is not None\', because identity is the intended test and avoids overloaded equality.'],
                    ['Are Python variables typed?', 'No. Names are bound to objects, and objects have types; a name can be rebound to an object of a different type.'],
                ],
                mcq: [
                    'front' => 'What happens when one list is assigned to another name and then mutated?',
                    'correct' => 'Both names refer to the same list, so the change is visible through either name',
                    'distractors' => ['The list is copied automatically', 'Python raises an error on mutation and requires an explicit copy first'],
                    'explanation' => 'Assignment binds a reference; it does not copy the list.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the copies before you assign', 'One list assigned to a second name → 1 list, 2 names', 'A shallow copy of 1,000,000 items → 1 new outer list'],
                    steps: [
                        'Check the type before you compare or add.',
                        'Use == for equal values and is for the same object.',
                        'Copy a list before you change a shared one.',
                        'Print the type when a value behaves strangely.',
                    ],
                    pair: [
                        'avoid' => 'A list copied with = and then changed.',
                        'prefer' => 'A list copied with list() or a slice.',
                    ],
                    tip: 'A tuple cannot change, which is why it can be a dictionary key.',
                    glossary: [
                        'Immutable' => 'A value that cannot change after it is created.',
                        'Reference' => 'A name that points at one object in memory.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'control-flow-and-iteration',
                title: 'Control Flow & Iteration',
                lessonTitle: 'Conditionals, Loops, and Pythonic Iteration',
                description: 'Express decisions and repetition clearly and safely.',
                subject: 'Python',
                category: 'python-foundations',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Iterate over values, not indexes',
                introParagraph: 'Python\'s iteration protocol lets you loop over any iterable directly. Choosing the right construct makes code shorter, safer, and easier to reason about.',
                imageSrc: '/images/lessons/python-automation/control-flow.svg',
                imageAlt: 'Diagram of conditionals, for loops, enumerate, and loop control',
                imageCaption: 'Prefer direct iteration and early returns over deeply nested control flow.',
                sections: [
                    [
                        'heading' => 'Conditionals and guard clauses',
                        'body' => 'Use <code>if</code>, <code>elif</code>, and <code>else</code> for mutually exclusive branches. Return early for invalid input instead of nesting the happy path. Python has no switch statement in older versions, but <code>match</code> provides structural pattern matching in modern versions. Keep conditions readable by naming intermediate booleans.',
                    ],
                    [
                        'heading' => 'For loops and the iteration protocol',
                        'body' => 'A <code>for</code> loop calls <code>iter()</code> and repeatedly calls <code>next()</code> until <code>StopIteration</code>. Iterate directly over items; use <code>enumerate()</code> when you need an index and <code>zip()</code> to pair iterables. Avoid modifying a list while iterating over it; build a new list instead.',
                    ],
                    [
                        'heading' => 'While loops and loop control',
                        'body' => 'Use <code>while</code> when the termination condition is not a finite collection. <code>break</code> exits the loop and <code>continue</code> skips to the next iteration. The loop <code>else</code> block runs only when no break occurred, which is useful for search patterns. Guard against infinite loops with a clear exit condition and progress.',
                    ],
                ],
                callout: 'If the loop needs an index, ask whether it needs the item instead.',
                objectives: ['Write clear conditionals with guard clauses', 'Use enumerate, zip, and direct iteration', 'Control loops with break, continue, and else'],
                takeaways: ['Direct iteration is safer than index arithmetic.', 'Early returns reduce nesting and cognitive load.', 'Loop else is useful but deserves a comment when non-obvious.'],
                basicPairs: [
                    ['When does a for loop\'s else block run?', 'When the loop completes without hitting a break.'],
                    ['Why avoid changing a list while iterating over it?', 'Mutation can skip elements or produce unpredictable results; iterate over a copy or build a new list.'],
                    ['What does enumerate provide?', 'Pairs of index and value while iterating, avoiding manual counter management.'],
                    ['What is a guard clause?', 'An early return or raise for invalid conditions, keeping the main path unindented and readable.'],
                ],
                mcq: [
                    'front' => 'When does a for loop\'s else block execute?',
                    'correct' => 'When the loop finishes without a break',
                    'distractors' => ['Every time the loop ends', 'Only when the loop is empty'],
                    'explanation' => 'The else clause is skipped when break exits the loop.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the passes over the data before you loop', '1,000,000 items with 3 loops → 3,000,000 passes', 'One loop that does all three jobs → 1,000,000 passes'],
                    steps: [
                        'Name the condition that ends the loop.',
                        'Prefer a for loop when you only need the items.',
                        'Use enumerate when you also need the position.',
                        'Check the break path and the loop else path.',
                    ],
                    pair: [
                        'avoid' => 'A while loop with an index that never advances.',
                        'prefer' => 'A for loop over the items themselves.',
                    ],
                    tip: 'A loop else clause runs only when the loop ends without break.',
                    glossary: [
                        'Iterable' => 'An object a loop can step through, such as a list.',
                        'Generator' => 'A function that yields values one at a time.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'functions-and-scope',
                title: 'Functions, Arguments & Scope',
                lessonTitle: 'Functions, Arguments, Scope, and Closures',
                description: 'Design small functions with explicit inputs and predictable state.',
                subject: 'Python',
                category: 'python-foundations',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Functions are the unit of reuse',
                introParagraph: 'A good function has one job, a clear name, and explicit inputs. Python\'s argument model and scoping rules are flexible, but that flexibility can hide bugs.',
                imageSrc: '/images/lessons/python-automation/functions-scope.svg',
                imageAlt: 'Diagram of positional, keyword, variadic arguments, and the LEGB scope rule',
                imageCaption: 'Explicit parameters and small functions make behaviour easy to test.',
                sections: [
                    [
                        'heading' => 'Parameters and call styles',
                        'body' => 'Positional arguments match by order; keyword arguments match by name. Defaults should be immutable. Use <code>*args</code> for extra positional values and <code>**kwargs</code> for extra keywords, but prefer explicit parameters in public APIs. Keyword-only parameters after <code>*</code> prevent call-site ambiguity.',
                    ],
                    [
                        'heading' => 'Scope and closures',
                        'body' => 'Python resolves names using the LEGB rule: local, enclosing, global, then built-in. Assignment inside a function creates a local unless declared global or nonlocal. A closure captures a variable from an enclosing scope; late binding means the captured value is read when the inner function runs, not when it is defined.',
                    ],
                    [
                        'heading' => 'Return values and side effects',
                        'body' => 'Prefer returning a value over mutating an argument in place unless mutation is the explicit purpose. Return early rather than using a mutable accumulator passed in from outside. Document non-obvious side effects, and keep I/O at the edges so the core logic stays testable.',
                    ],
                ],
                callout: 'A function that both computes and prints is two functions wearing one name.',
                objectives: ['Use positional, keyword, and variadic parameters correctly', 'Explain LEGB scope and closures', 'Separate pure computation from side effects'],
                takeaways: ['Immutable defaults prevent shared-state surprises.', 'Closures capture names, not values, until execution.', 'Small, explicit functions are easier to test and reuse.'],
                basicPairs: [
                    ['What is the LEGB rule?', 'Name resolution order: local, enclosing, global, then built-in scope.'],
                    ['Why can a closure see a changed variable?', 'It captures the enclosing variable by reference, so the value at call time is used.'],
                    ['How do you make a parameter keyword-only?', 'Place it after a bare * in the function signature.'],
                    ['When is mutating an argument acceptable?', 'When mutation is the documented purpose, such as appending to a caller-provided list; otherwise return a new value.'],
                ],
                mcq: [
                    'front' => 'What is the LEGB order for resolving a name?',
                    'correct' => 'Local, enclosing, global, built-in',
                    'distractors' => ['Global, local, built-in, enclosing', 'Built-in, global, local, enclosing'],
                    'explanation' => 'Python searches local, then enclosing, then global, then built-in scopes.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the call depth before you nest', '1,000 recursive calls → close to the default limit', '100,000 calls → raise the limit or use a loop'],
                    steps: [
                        'Give each parameter a clear name and type.',
                        'Use a default only for a value that never changes per call.',
                        'Return early instead of nesting conditions.',
                        'Keep the function at one job.',
                    ],
                    pair: [
                        'avoid' => 'A mutable default argument such as an empty list.',
                        'prefer' => 'A default of None and a new list inside the function.',
                    ],
                    tip: 'A mutable default is created once and shared by every call.',
                    glossary: [
                        'Scope' => 'The part of the code where a name can be read.',
                        'Closure' => 'A function that keeps a name from where it was defined.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'collections-and-comprehensions',
                title: 'Collections & Comprehensions',
                lessonTitle: 'Lists, Dicts, Sets, and Comprehensions',
                description: 'Choose the right container and transform data fluently.',
                subject: 'Python',
                category: 'data-apis',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Data structures carry intent',
                introParagraph: 'A list preserves order and duplicates; a set enforces uniqueness; a dictionary maps keys to values. Choosing the right container makes the algorithm and the intent obvious.',
                imageSrc: '/images/lessons/python-automation/collections.svg',
                imageAlt: 'Diagram comparing lists, tuples, dictionaries, sets, and comprehensions',
                imageCaption: 'Container choice determines lookup cost, ordering, and allowed duplicates.',
                sections: [
                    [
                        'heading' => 'Lists, tuples, and sequences',
                        'body' => 'Lists are mutable and ordered. Tuples are immutable and hashable when their contents are, so they work as dictionary keys and convey fixed records. Slicing returns a new sequence; negative indexes count from the end. Use <code>sorted()</code> for a new sorted list and <code>list.sort()</code> to sort in place.',
                    ],
                    [
                        'heading' => 'Dictionaries and sets',
                        'body' => 'Dictionaries provide average constant-time key lookup and preserve insertion order. Use <code>get()</code> with a default, or <code>setdefault()</code> when grouping. Sets provide membership tests and deduplication; operations such as union, intersection, and difference express intent better than manual loops.',
                    ],
                    [
                        'heading' => 'Comprehensions and generators',
                        'body' => 'List, dict, and set comprehensions transform and filter in one expression. Keep them short; if a comprehension needs multiple conditions and nested loops, a named function is clearer. Generator expressions produce values lazily and avoid building an intermediate list for large data.',
                    ],
                ],
                callout: 'A set answers does it exist; a list answers what order.',
                objectives: ['Select containers by access pattern and semantics', 'Use dictionary and set operations idiomatically', 'Write readable comprehensions and generators'],
                takeaways: ['Container choice changes both clarity and complexity.', 'Dictionaries preserve insertion order and offer fast key lookup.', 'Generators trade reusability for lower memory use.'],
                basicPairs: [
                    ['When should you use a set instead of a list?', 'When uniqueness and fast membership testing matter more than order and duplicates.'],
                    ['What does dict.setdefault do?', 'Returns the value for a key, inserting a default first if the key is absent, which is useful for grouping.'],
                    ['Why use a generator expression?', 'It yields values lazily, reducing memory use when the full collection is not needed.'],
                    ['Are tuples always hashable?', 'No. A tuple is hashable only if all of its elements are hashable.'],
                ],
                mcq: [
                    'front' => 'Which container is best for fast membership testing with no duplicates?',
                    'correct' => 'A set',
                    'distractors' => ['A list', 'A tuple'],
                    'explanation' => 'Sets provide average constant-time membership checks and enforce uniqueness.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the items before you build a list', '1,000,000 items in a list → about 8 MB of pointers', 'A generator holds one item at a time'],
                    steps: [
                        'Choose the collection from the lookup you need.',
                        'Use a set for membership and uniqueness.',
                        'Use a dict for a key to value map.',
                        'Keep a comprehension to one readable line.',
                    ],
                    pair: [
                        'avoid' => 'A list scanned to remove duplicates in a loop.',
                        'prefer' => 'A set, then a list only when the order matters.',
                    ],
                    tip: 'Membership in a list is a scan; membership in a set is close to constant.',
                    glossary: [
                        'Comprehension' => 'A short expression that builds a collection in one line.',
                        'Dictionary' => 'A mapping from keys to values with fast lookup.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'errors-files-and-context',
                title: 'Exceptions, Files & Context',
                lessonTitle: 'Exceptions, Files, JSON, and Context Managers',
                description: 'Handle failure explicitly and release resources reliably.',
                subject: 'Python',
                category: 'data-apis',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Failure is part of the interface',
                introParagraph: 'Files disappear, networks time out, and data is malformed. Good Python code expects failure, raises meaningful errors, and always closes what it opens.',
                imageSrc: '/images/lessons/python-automation/errors-files.svg',
                imageAlt: 'Diagram of try, except, else, finally and a with block managing a file',
                imageCaption: 'Catch only what you can handle, and let context managers release resources.',
                sections: [
                    [
                        'heading' => 'Structured exception handling',
                        'body' => 'Use <code>try</code> around the smallest possible block. Catch specific exception types, and let unexpected errors propagate. <code>else</code> runs when no exception occurred; <code>finally</code> always runs. Avoid bare <code>except:</code> because it hides programming errors and interrupts.',
                    ],
                    [
                        'heading' => 'Custom exceptions and error context',
                        'body' => 'Define application exceptions that describe domain failures, and chain them with <code>raise ... from</code> to preserve the original cause. Include actionable context in messages without leaking secrets. Callers can then decide whether to retry, fall back, or fail the request.',
                    ],
                    [
                        'heading' => 'Files, paths, and serialisation',
                        'body' => 'Use <code>pathlib.Path</code> for path operations and <code>with open(...)</code> so files close even on error. Specify encoding explicitly. JSON and CSV modules handle common formats; validate parsed data before trusting it. Context managers also work for locks, connections, and temporary directories.',
                    ],
                ],
                callout: 'Catch the error you can handle, not every error you can see.',
                objectives: ['Write precise try/except/else/finally blocks', 'Design and chain domain exceptions', 'Read and write files safely with context managers'],
                takeaways: ['Broad exception handling conceals defects.', 'Context managers guarantee cleanup on every exit path.', 'Validate external data before using it.'],
                basicPairs: [
                    ['When does the else block of a try statement run?', 'When the try block completes without raising an exception.'],
                    ['Why avoid a bare except?', 'It catches system exits and programming errors, making failures harder to diagnose.'],
                    ['What does \'raise NewError from original\' do?', 'It chains the original exception as the cause, preserving context for debugging.'],
                    ['Why specify encoding when opening text files?', 'The default depends on the platform, so explicit encoding prevents inconsistent reads and writes.'],
                ],
                mcq: [
                    'front' => 'When does the else block of a try statement run?',
                    'correct' => 'When no exception was raised in try',
                    'distractors' => ['Always, before finally', 'Only when an exception is caught'],
                    'explanation' => 'The else clause executes only when the try block succeeds.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the file size before you read it whole', 'A 5 GB log read at once → 5 GB in memory', 'Reading line by line → one line at a time'],
                    steps: [
                        'Open the file with a with statement.',
                        'Choose text or binary mode on purpose.',
                        'Read large files line by line.',
                        'Catch the error you can handle, not every error.',
                    ],
                    pair: [
                        'avoid' => 'A bare except that hides every failure.',
                        'prefer' => 'An except clause for the error you plan to handle.',
                    ],
                    tip: 'A with statement closes the file even when the code raises.',
                    glossary: [
                        'Context manager' => 'An object that sets up and cleans up around a with block.',
                        'JSON' => 'A text format for nested keys, lists, and values.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'modules-and-packages',
                title: 'Modules, Packages & Imports',
                lessonTitle: 'Modules, Packages, and Dependency Management',
                description: 'Structure code that grows beyond a single file.',
                subject: 'Python',
                category: 'python-engineering',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Imports are an architecture decision',
                introParagraph: 'Module boundaries determine what can change independently. A clean package layout keeps imports predictable and prevents circular dependencies.',
                imageSrc: '/images/lessons/python-automation/modules-packages.svg',
                imageAlt: 'Diagram of a package tree, import paths, and dependency layers',
                imageCaption: 'A package is a namespace with explicit boundaries, not just a folder.',
                sections: [
                    [
                        'heading' => 'How imports work',
                        'body' => 'When a module is imported, Python searches <code>sys.path</code>, executes the module once, and caches it in <code>sys.modules</code>. A module run directly has the name <code>__main__</code>, which is why the <code>if __name__ == \'__main__\'</code> guard prevents side effects during import. Absolute imports are clearer than relative imports in application code.',
                    ],
                    [
                        'heading' => 'Packages and public interfaces',
                        'body' => 'A package is a directory with an <code>__init__.py</code>, or a namespace package. Keep <code>__init__.py</code> light; re-export the public API deliberately. Avoid deep import chains and circular imports by separating domain logic from I/O and by depending on interfaces rather than concrete modules.',
                    ],
                    [
                        'heading' => 'Dependencies and environments',
                        'body' => 'Declare runtime and development dependencies separately. Pin versions for applications and use compatible ranges for libraries. Audit dependencies for vulnerabilities, remove unused packages, and never import from a virtual environment path or vendor directory by accident. Reproducible installs are part of the build.',
                    ],
                ],
                callout: 'If two modules import each other, the boundary is in the wrong place.',
                objectives: ['Explain Python\'s import and caching behaviour', 'Design a package with a deliberate public API', 'Manage runtime and development dependencies'],
                takeaways: ['Imports execute module code once and cache the module.', 'The main guard separates library code from script behaviour.', 'Dependency hygiene is part of application security.'],
                basicPairs: [
                    ['Why does Python cache imported modules?', 'To avoid re-executing module code; subsequent imports reuse the object in sys.modules.'],
                    ['What does the main guard prevent?', 'Running script-only code when the module is imported as a library.'],
                    ['How do you avoid circular imports?', 'Move shared contracts to a lower-level module, separate domain logic from I/O, and import inside functions only as a last resort.'],
                    ['Why keep __init__.py small?', 'It avoids heavy import side effects and makes the package\'s public API explicit, so importing the package stays cheap and predictable.'],
                ],
                mcq: [
                    'front' => 'What does the main guard prevent?',
                    'correct' => 'Script-only code from running on import',
                    'distractors' => ['Modules from being cached', 'Circular imports entirely'],
                    'explanation' => 'The guard ensures code runs only when the file is executed as a script.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the imports before you package', '50 modules in one folder → a flat layout that is hard to trace', 'One package per feature → clear ownership'],
                    steps: [
                        'Put related modules in one package.',
                        'Import the module, not everything inside it.',
                        'Pin versions in a lock file.',
                        'Check for unused dependencies before release.',
                    ],
                    pair: [
                        'avoid' => 'A wildcard import that hides where a name came from.',
                        'prefer' => 'A named import that shows the source module.',
                    ],
                    tip: 'The __main__ guard keeps a module safe to import from a test.',
                    glossary: [
                        'Package' => 'A folder of modules that Python can import.',
                        'Lock file' => 'A record of the exact installed versions.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'objects-dataclasses-and-protocols',
                title: 'Classes, Dataclasses & Protocols',
                lessonTitle: 'Classes, Dataclasses, and Structural Typing',
                description: 'Model domain concepts without over-engineering.',
                subject: 'Python',
                category: 'python-engineering',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Use objects when behaviour and data belong together',
                introParagraph: 'Python supports object-oriented, functional, and procedural styles. Classes are most useful when they encapsulate state with invariants and behaviour, not merely to group unrelated functions.',
                imageSrc: '/images/lessons/python-automation/classes-dataclasses.svg',
                imageAlt: 'Diagram of classes, dataclasses, protocols, and composition',
                imageCaption: 'Prefer composition and small protocols over deep inheritance trees.',
                sections: [
                    [
                        'heading' => 'Classes and invariants',
                        'body' => 'An instance method receives <code>self</code>; a class method receives the class and is useful for alternate constructors; a static method receives neither. Keep invariants inside the class and expose behaviour rather than raw mutable state. Properties can validate or compute values while preserving attribute syntax.',
                    ],
                    [
                        'heading' => 'Dataclasses and value objects',
                        'body' => 'The <code>@dataclass</code> decorator generates initialisation, representation, and comparison methods. Use <code>frozen=True</code> for immutable value objects and <code>slots=True</code> to reduce memory. Dataclasses are a good fit for configuration, messages, and domain records; they are not a substitute for validation at system boundaries.',
                    ],
                    [
                        'heading' => 'Inheritance, composition, and protocols',
                        'body' => 'Inheritance expresses an is-a relationship and risks fragile base classes. Composition expresses has-a and is usually easier to change. A <code>Protocol</code> describes the methods a caller needs, enabling structural typing without forcing implementations to inherit from a base class.',
                    ],
                ],
                callout: 'Inheritance is a strong claim; composition is usually the safer one.',
                objectives: ['Design classes that protect invariants', 'Use dataclasses for clear value objects', 'Apply protocols and composition instead of deep hierarchies'],
                takeaways: ['Classes should own behaviour, not just expose data.', 'Frozen dataclasses make safe value objects concise.', 'Protocols decouple callers from concrete implementations.'],
                basicPairs: [
                    ['What does @dataclass generate?', 'Common methods such as __init__, __repr__, and __eq__, based on declared fields.'],
                    ['When should a dataclass be frozen?', 'When the value should be immutable and safely shareable, such as a domain identifier or configuration record.'],
                    ['What is structural typing?', 'Compatibility based on the methods and attributes an object provides, rather than its inheritance hierarchy.'],
                    ['Why can deep inheritance be fragile?', 'Changes to a base class ripple through subclasses, and behaviour becomes hard to trace across the hierarchy.'],
                ],
                mcq: [
                    'front' => 'What is structural typing?',
                    'correct' => 'Compatibility based on the methods an object provides',
                    'distractors' => ['Compatibility based only on inheritance', 'A way to compile Python to machine code'],
                    'explanation' => 'Protocols let callers depend on behaviour rather than a specific base class.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the fields before you write a class', 'One record with 12 fields and no defaults → 12 arguments per call', 'Dataclasses generate the setup for you'],
                    steps: [
                        'Write a dataclass for data that only holds values.',
                        'Use a Protocol when callers only need behaviour.',
                        'Keep state private unless a caller needs it.',
                        'Rely on the dataclass repr so logs read well.',
                    ],
                    pair: [
                        'avoid' => 'A base class used only to share one helper method.',
                        'prefer' => 'A Protocol or a plain function for shared behaviour.',
                    ],
                    tip: 'A dataclass gives equality and a readable repr with no extra code.',
                    glossary: [
                        'Dataclass' => 'A class that generates common methods from its fields.',
                        'Protocol' => 'A named set of methods a type must provide.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'http-apis-and-json',
                title: 'HTTP APIs & JSON',
                lessonTitle: 'Consuming HTTP APIs with Python',
                description: 'Call APIs reliably with timeouts, retries, and clear error handling.',
                subject: 'Python',
                category: 'data-apis',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'The network is a failure-prone dependency',
                introParagraph: 'An HTTP call can be slow, rate-limited, or partially successful. Treat every request as an operation that needs a timeout, a retry policy, and an explicit interpretation of the response.',
                imageSrc: '/images/lessons/python-automation/http-apis.svg',
                imageAlt: 'Diagram of an HTTP request, status codes, retries, and JSON parsing',
                imageCaption: 'Timeouts and idempotency decide whether a failed request is safe to retry.',
                sections: [
                    [
                        'heading' => 'Requests, headers, and status codes',
                        'body' => 'A request includes a method, URL, headers, and optional body. Status codes group into success, redirection, client error, and server error. Treat 4xx as caller problems that usually should not be retried, and 5xx or timeouts as potentially transient. Send an explicit user agent and authentication header.',
                    ],
                    [
                        'heading' => 'Timeouts, retries, and backoff',
                        'body' => 'Always set connect and read timeouts; an unbounded request can hang a worker. Retry only idempotent operations, with exponential backoff and jitter. Respect <code>Retry-After</code> when present. Cap attempts and log each failure with the request ID so repeated incidents are diagnosable.',
                    ],
                    [
                        'heading' => 'Parsing and validating JSON',
                        'body' => 'Decode JSON into Python objects, then validate required fields and types before use. Do not assume a successful status guarantees the expected schema. Handle pagination explicitly and avoid loading unbounded result sets into memory. Persist raw payloads only when needed, with sensitive fields redacted.',
                    ],
                ],
                callout: 'A request without a timeout is a request that can hang forever.',
                objectives: ['Construct requests with headers and timeouts', 'Apply safe retry and backoff policies', 'Validate JSON responses before using them'],
                takeaways: ['Timeouts bound failure and protect workers.', 'Retry only transient, idempotent operations.', 'Schema validation is separate from status-code checking.'],
                basicPairs: [
                    ['Which status codes are generally safe to retry?', 'Transient failures such as 429, 502, 503, and 504, subject to idempotency and a bounded policy.'],
                    ['Why add jitter to exponential backoff?', 'It spreads retries so many clients do not reconnect simultaneously and amplify the outage.'],
                    ['Why set both connect and read timeouts?', 'Connecting and waiting for a response can each hang separately; both need a bound.'],
                    ['What should you validate after decoding JSON?', 'Required fields, expected types, and business constraints before the data reaches application logic.'],
                ],
                mcq: [
                    'front' => 'Which status code is generally safe to retry if the operation is idempotent?',
                    'correct' => '503 Service Unavailable',
                    'distractors' => ['400 Bad Request', '401 Unauthorized'],
                    'explanation' => '503 is transient; 400 and 401 indicate caller or credential problems that retries will not fix.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the request cost before you retry', '1,000 requests with no timeout → 1,000 waits', 'A 10-second timeout caps each wait'],
                    steps: [
                        'Set a timeout on every request.',
                        'Retry only on transient status codes.',
                        'Read the status code before the JSON body.',
                        'Log the URL and the status for each failure.',
                    ],
                    pair: [
                        'avoid' => 'A retry loop that repeats a 401 error.',
                        'prefer' => 'Retries only on 429 and 5xx responses.',
                    ],
                    tip: 'A 5xx may succeed on retry; a 400 or 401 will not.',
                    glossary: [
                        'Timeout' => 'The limit on how long a request may wait.',
                        'Backoff' => 'Waiting longer between each repeated attempt.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'testing-and-quality',
                title: 'Testing & Static Quality',
                lessonTitle: 'Testing, Fixtures, Mocking, and Static Analysis',
                description: 'Build a test suite that catches regressions and explains failures.',
                subject: 'Python',
                category: 'python-engineering',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Tests are executable specifications',
                introParagraph: 'A good test fails for one clear reason and tells you what behaviour broke. Pytest\'s fixtures and parametrisation make that possible without repetitive setup.',
                imageSrc: '/images/lessons/python-automation/testing-quality.svg',
                imageAlt: 'Diagram of pytest fixtures, parametrised cases, mocks, and static checks',
                imageCaption: 'Fast unit tests and static checks catch different classes of defects.',
                sections: [
                    [
                        'heading' => 'Unit tests and fixtures',
                        'body' => 'Test behaviour through public interfaces, not private implementation details. Pytest fixtures provide reusable setup with explicit scope and teardown. Keep fixtures small and composable. Use temporary directories and in-memory databases for isolation, and assert on observable outcomes.',
                    ],
                    [
                        'heading' => 'Parametrisation and edge cases',
                        'body' => 'Parametrised tests run the same logic over a table of inputs. Cover empty values, boundaries, malformed input, and permission failures. Name cases so a failure identifies the scenario. Test the bug that was fixed; a regression test without the original failure is often just documentation.',
                    ],
                    [
                        'heading' => 'Mocking and static analysis',
                        'body' => 'Mock only boundaries you do not control, such as HTTP or time, and assert on the interaction you depend on. Over-mocking couples tests to implementation. Ruff catches style and common defects, mypy checks type consistency, and coverage reveals untested paths without proving correctness.',
                    ],
                ],
                callout: 'A test that passes without exercising the change proves nothing.',
                objectives: ['Write isolated tests with pytest fixtures', 'Cover boundaries with parametrised cases', 'Use mocks, Ruff, and mypy appropriately'],
                takeaways: ['Test observable behaviour, not private structure.', 'Edge cases and regression tests provide most of the value.', 'Coverage is a map, not a quality score.'],
                basicPairs: [
                    ['What is a pytest fixture?', 'A reusable setup function whose return value or yield is injected into tests, with optional scope and teardown.'],
                    ['When is mocking appropriate?', 'At external boundaries such as network calls, clocks, or third-party services that are slow or nondeterministic.'],
                    ['What does mypy check?', 'Static type consistency based on annotations, catching mismatches before runtime.'],
                    ['Does high coverage guarantee correctness?', 'No. It shows which lines ran, not whether assertions verified the right behaviour.'],
                ],
                mcq: [
                    'front' => 'When is mocking most appropriate?',
                    'correct' => 'At an external boundary such as an HTTP API',
                    'distractors' => ['For every internal function', 'To replace assertions'],
                    'explanation' => 'Mocks isolate nondeterministic or slow dependencies without coupling tests to internal structure.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the suite time before you add mocks', '100 tests at 50 ms → 5 seconds', '100 tests that call the network → minutes and flaky'],
                    steps: [
                        'Test the behaviour, not the private calls.',
                        'Use a fixture for shared setup.',
                        'Mock the slow or random dependency.',
                        'Run the suite on every change.',
                    ],
                    pair: [
                        'avoid' => 'A test that asserts the order of internal calls.',
                        'prefer' => 'A test that asserts the returned result.',
                    ],
                    tip: 'A mock that mirrors the real response keeps the test honest.',
                    glossary: [
                        'Fixture' => 'Setup data or objects that a test uses.',
                        'Mock' => 'A stand-in for a dependency the test does not need.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'automating-files-and-os',
                title: 'Automating Files & the OS',
                lessonTitle: 'Automating Files, Processes, and Scheduled Work',
                description: 'Replace repetitive manual operations with safe, observable scripts.',
                subject: 'Python',
                category: 'automation-reliability',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Automation multiplies both speed and mistakes',
                introParagraph: 'A script that renames one file is convenient; a script that renames ten thousand needs idempotency, logging, and a dry-run mode.',
                imageSrc: '/images/lessons/python-automation/automating-files.svg',
                imageAlt: 'Diagram of pathlib operations, subprocess calls, dry runs, and scheduling',
                imageCaption: 'Make automation idempotent, observable, and safe to rerun.',
                sections: [
                    [
                        'heading' => 'Paths, files, and bulk operations',
                        'body' => 'Use <code>pathlib</code> to join, resolve, and glob paths without string concatenation. Check existence explicitly and handle symlinks deliberately. For bulk changes, compute the full plan first, log it, and support a dry run. Move or rename with collision handling rather than silently overwriting.',
                    ],
                    [
                        'heading' => 'Subprocesses and exit codes',
                        'body' => 'Run external commands with <code>subprocess.run()</code>, passing an argument list and avoiding <code>shell=True</code> with untrusted input. Set a timeout, capture output for diagnostics, and check the return code. Environment variables and working directories should be explicit so the script behaves the same under cron.',
                    ],
                    [
                        'heading' => 'Scheduling and observability',
                        'body' => 'Cron or systemd timers run scripts without a terminal. Log to stdout or a file with timestamps and a run identifier, and make partial failure recoverable. Use file locks or idempotent state checks to prevent overlapping runs. Alert on failure rather than waiting for someone to notice missing output.',
                    ],
                ],
                callout: 'A dry run is cheaper than restoring from backup.',
                objectives: ['Perform safe bulk file operations with pathlib', 'Invoke subprocesses with timeouts and exit-code checks', 'Schedule idempotent jobs with useful logs'],
                takeaways: ['Plan bulk changes before applying them.', 'Never pass untrusted input through a shell string.', 'Scheduled jobs need locking, logging, and alerting.'],
                basicPairs: [
                    ['Why avoid shell=True with untrusted input?', 'It enables command injection because the shell interprets metacharacters in the input.'],
                    ['What makes a script idempotent?', 'Running it repeatedly produces the same end state without duplicating or corrupting work.'],
                    ['Why use a file lock for scheduled jobs?', 'To prevent overlapping runs that can corrupt shared state or duplicate output.'],
                    ['Why log a run identifier?', 'It lets you correlate all messages and artifacts from one execution during debugging.'],
                ],
                mcq: [
                    'front' => 'Why avoid shell=True with untrusted input?',
                    'correct' => 'It allows command injection through shell metacharacters',
                    'distractors' => ['It disables exit codes', 'It runs a shell command string without a timeout or argument escaping'],
                    'explanation' => 'Passing an argument list avoids shell interpretation of untrusted values.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the files before you loop', '10,000 files renamed one by one → 10,000 operations', 'A dry run shows every change before it happens'],
                    steps: [
                        'List the files and the exact change.',
                        'Run the script on a copy first.',
                        'Pass arguments as a list, not a shell string.',
                        'Schedule the job with a lock against overlap.',
                    ],
                    pair: [
                        'avoid' => 'A shell command built from a user-supplied file name.',
                        'prefer' => 'A subprocess call with an argument list.',
                    ],
                    tip: 'A dry run that prints the plan costs one minute and saves the folder.',
                    glossary: [
                        'Dry run' => 'A run that reports what would change without changing it.',
                        'Idempotent' => 'A job that gives the same result when run twice.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'packaging-cli-and-observability',
                title: 'Packaging, CLI & Observability',
                lessonTitle: 'Packaging, Command-Line Design, and Production Observability',
                description: 'Ship Python tools that are easy to install, operate, and debug.',
                subject: 'Python',
                category: 'automation-reliability',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'A tool is not finished until someone else can run it',
                introParagraph: 'Packaging, a clear command-line interface, and structured logs turn a script into an operable tool. These concerns are part of the design, not polish added later.',
                imageSrc: '/images/lessons/python-automation/packaging-observability.svg',
                imageAlt: 'Diagram of pyproject packaging, CLI arguments, structured logs, and metrics',
                imageCaption: 'Installable packages and observable runs make automation maintainable.',
                sections: [
                    [
                        'heading' => 'Packaging and entry points',
                        'body' => 'Declare build metadata and dependencies in <code>pyproject.toml</code>. A console entry point creates an executable command that calls a function. Build a wheel and install it in a clean environment to verify the package includes every needed file. Pin the Python version range the project supports.',
                    ],
                    [
                        'heading' => 'Command-line interface design',
                        'body' => 'Use <code>argparse</code> or a library such as Click or Typer. Provide sensible defaults, required arguments, help text, and a <code>--dry-run</code> for destructive operations. Exit with meaningful status codes: zero for success, non-zero for failure. Keep machine-readable output separable from human progress messages.',
                    ],
                    [
                        'heading' => 'Logging, metrics, and secrets',
                        'body' => 'Use the logging module with structured fields rather than print statements. Log at appropriate levels and include correlation identifiers. Emit metrics for duration, success, and volume. Read secrets from environment variables or a secret manager, never from committed files, and redact them from logs and exception traces.',
                    ],
                ],
                callout: 'If the tool cannot explain its failure, it is not ready for automation.',
                objectives: ['Package a Python application with a console entry point', 'Design a predictable command-line interface', 'Add structured logging and protect secrets'],
                takeaways: ['Test installation in a clean environment, not just the dev checkout.', 'Exit codes and help text are part of the interface.', 'Structured logs make production failures diagnosable.'],
                basicPairs: [
                    ['What does a console entry point do?', 'It exposes a Python function as an installed command-line executable.'],
                    ['Why test a wheel in a clean environment?', 'It catches missing package data, undeclared dependencies, and import assumptions hidden by the dev environment.'],
                    ['What exit code should a successful CLI return?', 'Zero; non-zero signals failure to shells and schedulers.'],
                    ['How should secrets be supplied?', 'Through environment variables or a dedicated secret manager, never committed files or hardcoded strings.'],
                ],
                mcq: [
                    'front' => 'Why test an installed wheel in a clean environment?',
                    'correct' => 'To catch missing files and undeclared dependencies',
                    'distractors' => ['To improve runtime speed', 'To generate type hints for the packaged modules'],
                    'explanation' => 'A clean install verifies the package is self-contained and correctly declared.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the install size before you publish', 'One package with 20 dependencies → 20 installs for every user', 'A clean install in a fresh environment shows the truth'],
                    steps: [
                        'Give the package a name that matches its import.',
                        'Write a console entry point for the main command.',
                        'Install it in a clean environment before release.',
                        'Log one line per run with the outcome.',
                    ],
                    pair: [
                        'avoid' => 'A package that only works on the author machine.',
                        'prefer' => 'A package installed from scratch in a clean environment.',
                    ],
                    tip: 'If the command cannot explain a failure in one line, the log is too quiet.',
                    glossary: [
                        'Entry point' => 'The command a package registers when it is installed.',
                        'Clean install' => 'An install into an empty environment.',
                    ],
                ),
            ),
        ];
    }
}
