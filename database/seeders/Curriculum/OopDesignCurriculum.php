<?php

namespace Database\Seeders\Curriculum;

class OopDesignCurriculum extends CourseCurriculum
{
    public function course(): array
    {
        return [
            'name' => 'Object-Oriented Programming & Design',
            'description' => 'Write clean, modular, testable object-oriented software using encapsulation, interfaces, composition, SOLID principles, and practical design patterns.',
            'module_title' => 'OOP & Clean Design',
            'module_description' => 'Twelve illustrated lessons on structuring maintainable classes, patterns, and tests.',
            'learner_badge_name' => 'OOP & Clean Design Graduate',
            'learner_badge_description' => 'Completed all 12 lessons in Object-Oriented Programming & Design.',
        ];
    }

    public function categories(): array
    {
        return [
            [
                'name' => 'OOP Fundamentals',
                'slug' => 'oop-fundamentals',
                'description' => 'Encapsulation, immutability, abstraction, composition and polymorphism.',
                'sort_order' => 11,
            ],
            [
                'name' => 'Architecture & Patterns',
                'slug' => 'architecture-patterns',
                'description' => 'SOLID principles, design patterns, error handling and testable OOP design.',
                'sort_order' => 12,
            ],
        ];
    }

    public function topics(): array
    {
        return [
            [
                'slug' => 'classes-objects-and-encapsulation',
                'title' => 'Classes, Objects & Encapsulation',
                'lesson_title' => 'Encapsulation: Protecting State Behind Clean Methods',
                'description' => 'Design classes that guard their own invariants instead of exposing raw mutable fields.',
                'subject' => 'Object-Oriented Programming',
                'category' => 'oop-fundamentals',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Encapsulation is about invariants, not getters and setters',
                    'A class bundles data with the behaviour that keeps that data valid. Making fields <code>private</code> and exposing intention-revealing methods like <code>deposit()</code> and <code>withdraw()</code> ensures an account can never enter an illegal state.',
                    '/images/lessons/oop-design/classes-encapsulation.svg',
                    'Comparison of Public Interface methods versus hidden Private State inside a class',
                    'Hiding internal storage lets you refactor how data is kept without breaking any caller.',
                    [
                        [
                            'heading' => 'Tell, don’t ask',
                            'body' => 'Instead of pulling raw fields out of an object to run business checks elsewhere, ask the object to perform the domain operation itself.',
                        ],
                    ],
                    'Auto-generating public setters for every private property defeats encapsulation — expose domain actions instead.',
                    [
                        'A class is a blueprint; an object is a runtime instance with state.',
                        'Encapsulation protects invariants by hiding raw internal state.',
                        'Intention-revealing methods keep business rules in one place.',
                    ],
                ),
                'objectives' => [
                    'Distinguish a class blueprint from an object instance.',
                    'Protect domain invariants using private properties and public methods.',
                    'Apply the "Tell, Don’t Ask" principle to avoid anaemic models.',
                ],
                'key_takeaways' => [
                    'Encapsulation hides how state is stored so internals can evolve safely.',
                    'Domain methods guard rules better than raw public setters.',
                    'Keep public APIs small and focused.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Why is adding public setters for every private field an anti-pattern?', 'It lets external code bypass business rules and put the object into an invalid state, defeating encapsulation.'],
                        ['What is a domain invariant?', 'A rule that must always remain true for an object (for example, a bank balance cannot drop below its overdraft limit).'],
                        ['What does "Tell, Don’t Ask" recommend?', 'Tell an object to perform an action using its own state instead of querying its fields and making decisions outside it.'],
                    ],
                    [
                        'front' => 'What is the primary goal of encapsulation in object-oriented design?',
                        'correct' => 'Hide internal representation and protect object invariants',
                        'distractors' => ['Make every property globally mutable', 'Eliminate all methods from a class'],
                        'explanation' => 'Encapsulation keeps internal state private behind a controlled public interface.',
                    ],
                ),
            ],
            [
                'slug' => 'constructors-and-immutability',
                'title' => 'Constructors & Immutability',
                'lesson_title' => 'Constructors, Invariants, and Immutable Value Objects',
                'description' => 'Validate objects at creation time and use readonly value objects to eliminate shared-state bugs.',
                'subject' => 'Object-Oriented Programming',
                'category' => 'oop-fundamentals',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Make invalid states unrepresentable',
                    'A well-designed constructor validates its inputs immediately so an object is valid from line one. Pair that with <code>readonly</code> immutable value objects (like <code>Money</code>, <code>EmailAddress</code>, or <code>DateRange</code>) so values can be shared freely without surprise mutations.',
                    '/images/lessons/oop-design/constructors-immutability.svg',
                    'Comparison of Mutable Object shared-reference risk versus Immutable Value Object safety',
                    'Immutable value objects return new instances on operations like add() instead of mutating in place.',
                    [
                        [
                            'heading' => 'Value objects vs. entities',
                            'body' => 'An <strong>Entity</strong> (like <code>User</code> or <code>Course</code>) is defined by its unique ID even if its name changes. A <strong>Value Object</strong> (like <code>Money(500, "PHP")</code>) has no ID — two instances with the same values are equal.',
                        ],
                    ],
                    'Validate once in a value object constructor instead of repeating the same if-checks across ten controllers.',
                    [
                        'Constructors should enforce required invariants immediately.',
                        'Immutable objects eliminate accidental aliasing and side-effect bugs.',
                        'Value objects are compared by value; entities are compared by ID.',
                    ],
                ),
                'objectives' => [
                    'Enforce invariants in constructors so half-valid objects cannot exist.',
                    'Build immutable value objects using readonly properties.',
                    'Distinguish entities from value objects.',
                ],
                'key_takeaways' => [
                    'Immutable objects are safe to share across methods and tests.',
                    'Value objects replace primitive obsession (raw strings/ints everywhere).',
                    'Named static constructors (e.g. Money::fromPesos()) make intent crystal clear.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['How does an immutable Money::add() method work?', 'It leaves the original Money object unchanged and returns a brand-new Money instance with the summed amount.'],
                        ['What is the difference between an Entity and a Value Object?', 'An Entity is identified by a unique ID; a Value Object is defined purely by its attributes and is immutable.'],
                        ['Why should invariants be checked inside the constructor?', 'So it is impossible to hold a reference to a half-constructed or invalid object.'],
                    ],
                    [
                        'front' => 'Which PHP 8 keyword prevents a property from being reassigned after construction?',
                        'correct' => 'readonly',
                        'distractors' => ['static', 'abstract'],
                        'explanation' => 'readonly properties can be initialised once (typically in the constructor) and cannot be modified afterward.',
                    ],
                ),
            ],
            [
                'slug' => 'abstraction-and-interfaces',
                'title' => 'Abstraction & Interfaces',
                'lesson_title' => 'Abstraction: Programming to Interfaces, Not Implementations',
                'description' => 'Use narrow interfaces to decouple business logic from third-party SDKs and enable fast tests.',
                'subject' => 'Object-Oriented Programming',
                'category' => 'oop-fundamentals',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Depend on what, not how',
                    'An interface defines a contract of methods without dictating how they are implemented. When your checkout service depends on <code>PaymentGateway</code> instead of a specific vendor SDK, swapping providers or injecting a fast test fake takes one line.',
                    '/images/lessons/oop-design/abstraction-interfaces.svg',
                    'Layered abstraction diagram showing CheckoutService depending on PaymentGateway interface backed by Stripe, PayMaya, or FakePaymentGateway',
                    'Interfaces create clean architectural seams between your core domain and external infrastructure.',
                    [
                        [
                            'heading' => 'Avoid premature interfaces',
                            'body' => 'You do not need an interface for every single class. Introduce an interface at real boundaries: external APIs, storage/mail drivers, payment providers, or pluggable algorithms.',
                        ],
                    ],
                    'Keep interfaces small and capability-focused (1–3 methods) so every implementation can satisfy them cleanly.',
                    [
                        'Interfaces define a contract independently of concrete implementations.',
                        'Programming to interfaces decouples domain logic from external vendors.',
                        'Use interfaces at real architectural boundaries, not everywhere blindly.',
                    ],
                ),
                'objectives' => [
                    'Define narrow, cohesive interfaces at system boundaries.',
                    'Explain how interfaces enable swapping implementations and writing fast tests.',
                    'Avoid unnecessary one-to-one interfaces for internal concrete classes.',
                ],
                'key_takeaways' => [
                    'Interfaces specify behaviour ("what"), implementations handle mechanics ("how").',
                    'Small interfaces are easier to implement, mock, and evolve.',
                    'Great for gateways, storage, notifications, and pluggable strategies.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Why is depending on a PaymentGateway interface better than depending directly on StripeSdk?', 'You can swap payment providers or inject an in-memory fake in tests without changing CheckoutService.'],
                        ['When is an interface NOT needed?', 'For simple internal value objects or classes with a single obvious implementation and no external boundary.'],
                        ['Can a PHP class implement multiple interfaces at once?', 'Yes — a class can implement as many interfaces as needed, unlike single class inheritance.'],
                    ],
                    [
                        'front' => 'What does an interface define in object-oriented programming?',
                        'correct' => 'A contract of method signatures without concrete implementation details',
                        'distractors' => ['Private database columns', 'Global mutable variables'],
                        'explanation' => 'Interfaces specify what operations a type supports so callers stay decoupled from concrete classes.',
                    ],
                ),
            ],
            [
                'slug' => 'inheritance-vs-composition',
                'title' => 'Inheritance vs. Composition',
                'lesson_title' => 'Favouring Composition Over Deep Inheritance',
                'description' => 'Avoid brittle class hierarchies by composing small, focused collaborators.',
                'subject' => 'Object-Oriented Programming',
                'category' => 'oop-fundamentals',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Why deep inheritance breaks down',
                    'Inheritance ("is-a") couples a subclass tightly to its parent’s internals. As requirements mix and match (e.g. a report that is both cached AND encrypted AND CSV-formatted), inheritance explodes into dozens of awkward subclasses.',
                    '/images/lessons/oop-design/inheritance-vs-composition.svg',
                    'Comparison of tightly coupled Inheritance versus flexible Composition with injected collaborators',
                    'Composition ("has-a") lets you assemble behaviours like building blocks and swap them at runtime.',
                    [
                        [
                            'heading' => 'When inheritance still makes sense',
                            'body' => 'Shallow 1-level inheritance works well for true shared framework bases (like a base <code>CourseCurriculum</code> or custom exception hierarchy), as long as the parent stays small and stable.',
                        ],
                    ],
                    'If you find yourself overriding a parent method to throw "NotSupportedException", you wanted composition, not inheritance.',
                    [
                        'Inheritance models strict "is-a"; composition models flexible "has-a".',
                        'Composition prevents fragile base-class ripple effects.',
                        'Keep any inheritance hierarchy shallow (1–2 levels max).',
                    ],
                ),
                'objectives' => [
                    'Contrast inheritance ("is-a") and composition ("has-a").',
                    'Refactor a fragile multi-level hierarchy into composed collaborators.',
                    'Recognise the few cases where shallow inheritance is appropriate.',
                ],
                'key_takeaways' => [
                    'Composition makes behaviour swappable at runtime.',
                    'Deep inheritance hierarchies create tight coupling.',
                    'Delegate focused tasks to injected helper objects.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Why is composition generally preferred over deep inheritance?', 'Composition avoids tight coupling to parent internals, prevents subclass explosion, and lets behaviours be swapped at runtime.'],
                        ['What is a warning sign that inheritance was the wrong choice?', 'When a subclass overrides inherited methods just to disable them or throw an unsupported error.'],
                        ['How does composition share behaviour between classes?', 'By injecting a shared collaborator object and delegating calls to it ("has-a").'],
                    ],
                    [
                        'front' => 'Which relationship best describes composition in OOP?',
                        'correct' => 'Has-a (delegating to injected collaborators)',
                        'distractors' => ['Is-a (extending a parent class)', 'Global static sharing'],
                        'explanation' => 'Composition builds complex behaviour by combining objects that each handle one focused job.',
                    ],
                ),
            ],
            [
                'slug' => 'polymorphism-and-dynamic-dispatch',
                'title' => 'Polymorphism & Dynamic Dispatch',
                'lesson_title' => 'Polymorphism: Replacing Conditionals with Objects',
                'description' => 'Use subtype polymorphism and dynamic dispatch to keep code open for new variants.',
                'subject' => 'Object-Oriented Programming',
                'category' => 'oop-fundamentals',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'One call site, many behaviours',
                    'Polymorphism means different classes share the same method signature and each executes its own implementation when called. At runtime, <strong>dynamic dispatch</strong> invokes the concrete class’s method automatically — no giant <code>switch ($card->type)</code> needed.',
                    '/images/lessons/oop-design/polymorphism-dispatch.svg',
                    'Polymorphism flow showing a uniform grader->grade() call dispatched to McqGrader, ClozeGrader, or new types',
                    'Adding a new card grader means adding one new class rather than editing five switch statements.',
                    [
                        [
                            'heading' => 'When a switch is still fine',
                            'body' => 'If a tiny closed enum only switches in one place, a simple PHP <code>match</code> expression is clear and concise. Reach for polymorphism when the same type switch repeats across multiple files.',
                        ],
                    ],
                    'If adding one new variant forces you to hunt down switch statements in four different classes, refactor to polymorphism.',
                    [
                        'Polymorphism lets callers treat different implementations uniformly.',
                        'Dynamic dispatch chooses the right method at runtime based on the object’s class.',
                        'Use polymorphism when type branching repeats across the codebase.',
                    ],
                ),
                'objectives' => [
                    'Explain subtype polymorphism and runtime dynamic dispatch.',
                    'Refactor repeated type-checking conditionals into polymorphic classes.',
                    'Know when a single match expression is simpler than a full class hierarchy.',
                ],
                'key_takeaways' => [
                    'Callers depend on the shared interface, not concrete types.',
                    'New variants plug in cleanly without editing existing callers.',
                    'Avoid over-engineering when a single match handles a small closed set.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['What is dynamic dispatch?', 'The runtime mechanism that resolves a method call on an interface/base type to the concrete object’s implementation.'],
                        ['When is polymorphism better than a switch/match statement?', 'When the same type-based branching is duplicated across multiple classes or new variants are added frequently.'],
                        ['What does subtype polymorphism allow a collection of QuestionGrader objects to do?', 'Iterate and call $grader->grade($answer) uniformly regardless of each element’s concrete class.'],
                    ],
                    [
                        'front' => 'Which OOP principle lets different classes respond to the same method call with their own behaviour?',
                        'correct' => 'Polymorphism',
                        'distractors' => ['Serialisation', 'Compilation'],
                        'explanation' => 'Polymorphism enables uniform calls that dispatch to each concrete type’s implementation.',
                    ],
                ),
            ],
            [
                'slug' => 'solid-srp-and-ocp',
                'title' => 'SOLID: SRP & Open–Closed',
                'lesson_title' => 'SOLID Part 1: Single Responsibility and Open–Closed',
                'description' => 'Keep classes cohesive with SRP and extensible without risky edits using OCP.',
                'subject' => 'Object-Oriented Programming',
                'category' => 'architecture-patterns',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Cohesion and safe extension',
                    'The first two SOLID principles target the two biggest causes of messy codebases: "God classes" that know too much, and brittle code that breaks whenever a new feature is added.',
                    '/images/lessons/oop-design/solid-srp-ocp.svg',
                    'Comparison of Single Responsibility Principle (one reason to change) and Open-Closed Principle (extend without modifying)',
                    'Split unrelated responsibilities into focused services and use interfaces so new behaviours plug in cleanly.',
                    [
                        [
                            'heading' => 'SRP is about actors, not tiny 1-line files',
                            'body' => 'Single Responsibility does not mean a class can only have one method — it means all its methods belong to one cohesive responsibility (e.g. computing grades, not also sending emails and rendering PDFs).',
                        ],
                    ],
                    'If a single class imports Eloquent, PDF libraries, SMTP mailers, and HTTP clients all at once, it is time to split responsibilities.',
                    [
                        'SRP: a class should have one cohesive responsibility / reason to change.',
                        'OCP: open for extension, closed for risky modification.',
                        'Interfaces and strategy objects make OCP practical.',
                    ],
                ),
                'objectives' => [
                    'Identify SRP violations ("God classes") and split them cleanly.',
                    'Apply the Open–Closed Principle using interfaces or plugins.',
                    'Balance cohesion without fragmenting code into trivial one-line wrappers.',
                ],
                'key_takeaways' => [
                    'Cohesive classes are easier to name, read, and unit test.',
                    'OCP lets you ship new variants without touching battle-tested code.',
                    'Group code that changes for the same reason together.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Does the Single Responsibility Principle mean every class can have only one method?', 'No — it means a class should have one cohesive responsibility (one reason to change), which may involve several related methods.'],
                        ['What does the Open–Closed Principle state?', 'Software entities should be open for extension (adding new behaviour) but closed for modification of existing working code.'],
                        ['How do you spot an SRP violation in a Laravel controller?', 'When the controller handles validation, complex domain math, external API calls, and email formatting all inline.'],
                    ],
                    [
                        'front' => 'Adding a new export format by creating a new class implementing ReportExporter follows which principle?',
                        'correct' => 'Open–Closed Principle (OCP)',
                        'distractors' => ['Global State Pattern', 'Tight Coupling'],
                        'explanation' => 'You extended the system with a new exporter without modifying existing export logic.',
                    ],
                ),
            ],
            [
                'slug' => 'solid-lsp-isp-and-dip',
                'title' => 'SOLID: LSP, ISP & DIP',
                'lesson_title' => 'SOLID Part 2: Liskov, Interface Segregation, and Dependency Inversion',
                'description' => 'Design substitutable subtypes, lean interfaces, and constructor-injected dependencies.',
                'subject' => 'Object-Oriented Programming',
                'category' => 'architecture-patterns',
                'estimated_minutes' => 35,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Contracts that never surprise callers',
                    'The remaining three SOLID principles ensure that abstractions actually work in practice: subtypes honour parent guarantees (<strong>LSP</strong>), interfaces stay slim (<strong>ISP</strong>), and high-level logic depends on abstractions rather than low-level concrete classes (<strong>DIP</strong>).',
                    '/images/lessons/oop-design/solid-lsp-isp-dip.svg',
                    'Four-card grid covering Liskov Substitution, Interface Segregation, Dependency Inversion, and their combined payoff',
                    'Constructor dependency injection is the everyday way Laravel and modern OOP apps apply DIP.',
                    [
                        [
                            'heading' => 'Why fat interfaces hurt',
                            'body' => 'If a <code>WorkerInterface</code> forces a read-only bot to implement <code>deleteDatabase()</code>, classes end up with empty stub methods. Splitting into small role interfaces fixes this immediately.',
                        ],
                    ],
                    'Inject dependencies through the constructor instead of calling `new ConcreteService()` deep inside business logic.',
                    [
                        'LSP: any subtype must work wherever its base type is expected.',
                        'ISP: prefer several small role interfaces over one bloated interface.',
                        'DIP: high-level modules depend on abstractions injected via constructors.',
                    ],
                ),
                'objectives' => [
                    'Spot Liskov Substitution violations where a subtype breaks caller assumptions.',
                    'Split bloated interfaces into focused role interfaces (ISP).',
                    'Apply Dependency Inversion using constructor injection.',
                ],
                'key_takeaways' => [
                    'Subtypes must not weaken guarantees or throw unexpected errors.',
                    'Small interfaces prevent dummy unimplemented methods.',
                    'Dependency Inversion makes business logic independent of infrastructure.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['What does the Liskov Substitution Principle require?', 'Any instance of a subtype must be usable wherever its parent type is expected without breaking behaviour or contracts.'],
                        ['How does Interface Segregation prevent dummy methods?', 'By splitting large interfaces into smaller role-specific ones so classes only implement methods they genuinely support.'],
                        ['How is Dependency Inversion commonly implemented in Laravel?', 'By type-hinting an interface in the constructor and binding the concrete implementation in a service provider.'],
                    ],
                    [
                        'front' => 'Which SOLID principle recommends injecting abstractions into high-level services instead of instantiating low-level classes directly?',
                        'correct' => 'Dependency Inversion Principle (DIP)',
                        'distractors' => ['Single Responsibility Principle (SRP)', 'Liskov Substitution Principle (LSP)'],
                        'explanation' => 'DIP states that both high-level and low-level modules should depend on abstractions.',
                    ],
                ),
            ],
            [
                'slug' => 'creational-patterns-factory-builder',
                'title' => 'Creational Patterns: Factory & Builder',
                'lesson_title' => 'Creational Patterns: Factory Method and Builder',
                'description' => 'Keep object creation clean when choosing subclasses dynamically or configuring complex objects.',
                'subject' => 'Object-Oriented Programming',
                'category' => 'architecture-patterns',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Taming complex object construction',
                    'Simple objects only need <code>new User(...)</code>. When construction requires choosing among several concrete classes at runtime or setting many optional fields, creational patterns keep callers readable.',
                    '/images/lessons/oop-design/creational-patterns.svg',
                    'Comparison of Factory Method (decoupling concrete creation) and Builder Pattern (step-by-step fluent construction)',
                    'Use a Factory to pick WHICH implementation to build; use a Builder to assemble HOW a complex object is configured.',
                    [
                        [
                            'heading' => 'Everyday Laravel examples',
                            'body' => 'Eloquent’s query builder (<code>User::query()->where(...)->limit(10)->get()</code>) is a classic Builder, while Laravel’s Mail/Queue/Filesystem managers act as Factories returning driver instances.',
                        ],
                    ],
                    'Avoid the Singleton anti-pattern for mutable application state — especially in long-running workers like Laravel Octane.',
                    [
                        'Factories centralise concrete class selection in one place.',
                        'Builders replace confusing multi-argument constructors with fluent steps.',
                        'Avoid global mutable Singletons; prefer scoped dependency injection.',
                    ],
                ),
                'objectives' => [
                    'Use a Factory to decouple callers from concrete class instantiation.',
                    'Use a Builder to assemble complex objects cleanly.',
                    'Explain why mutable Singletons cause bugs in tests and Octane workers.',
                ],
                'key_takeaways' => [
                    'Factory chooses which concrete class to instantiate.',
                    'Builder constructs multi-option objects step by step.',
                    'Prefer DI container bindings over hand-rolled Singletons.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['What problem does the Builder pattern solve?', 'It avoids telescoping constructors with many optional parameters by configuring an object step by step via fluent methods.'],
                        ['What problem does a Factory solve?', 'It centralises the decision of which concrete class to instantiate so callers only depend on an interface.'],
                        ['Why are mutable Singletons risky in Laravel Octane?', 'State stored in a singleton persists across requests in the same worker process and can leak between users.'],
                    ],
                    [
                        'front' => 'Which creational pattern is used by Laravel’s fluent database query API (where()->orderBy()->get())?',
                        'correct' => 'Builder pattern',
                        'distractors' => ['Observer pattern', 'Adapter pattern'],
                        'explanation' => 'The Builder pattern lets callers chain configuration steps before producing the final query/result.',
                    ],
                ),
            ],
            [
                'slug' => 'structural-patterns-adapter-decorator',
                'title' => 'Structural Patterns: Adapter & Decorator',
                'lesson_title' => 'Structural Patterns: Adapter and Decorator',
                'description' => 'Wrap third-party SDKs behind clean adapters and layer caching or logging with decorators.',
                'subject' => 'Object-Oriented Programming',
                'category' => 'architecture-patterns',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Composing clean boundaries and layers',
                    'Structural patterns organise how objects connect together. <strong>Adapters</strong> translate an awkward external API into your app’s interface; <strong>Decorators</strong> wrap an existing implementation to add cross-cutting behaviour like caching or logging.',
                    '/images/lessons/oop-design/structural-patterns.svg',
                    'Comparison of Adapter Pattern (translating third-party APIs) and Decorator Pattern (layering caching/logging)',
                    'Adapters change the interface; Decorators keep the exact same interface while adding behaviour.',
                    [
                        [
                            'heading' => 'Stacking decorators cleanly',
                            'body' => 'Because a decorator implements the same interface it wraps, you can compose <code>new CachedCourseCatalog(new LoggingCourseCatalog(new DbCourseCatalog()))</code> without creating combinatorial subclasses.',
                        ],
                    ],
                    'Wrap every external third-party SDK in a thin Adapter so a vendor API change only touches one file in your repo.',
                    [
                        'Adapter translates an incompatible interface into the one your app expects.',
                        'Decorator wraps an object of the same interface to layer extra behaviour.',
                        'Decorators are composable at runtime without subclass explosion.',
                    ],
                ),
                'objectives' => [
                    'Isolate third-party SDKs using the Adapter pattern.',
                    'Add caching, retries, or logging using the Decorator pattern.',
                    'Contrast Adapter (changes interface) with Decorator (preserves interface).',
                ],
                'key_takeaways' => [
                    'Adapters shield domain code from vendor API churn.',
                    'Decorators keep core classes clean of logging/caching clutter.',
                    'Both rely on composition and small interfaces.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['What is the key structural difference between an Adapter and a Decorator?', 'An Adapter changes an object’s interface to match what callers expect; a Decorator keeps the same interface while adding behaviour.'],
                        ['Why wrap a third-party SDK in an Adapter?', 'So your domain code stays decoupled from vendor types and swapping or upgrading the SDK only affects the adapter.'],
                        ['Give a common real-world use of the Decorator pattern.', 'Wrapping a repository or HTTP client to add caching, metrics, or retry logic transparently.'],
                    ],
                    [
                        'front' => 'Wrapping a CourseCatalog implementation in a CachedCourseCatalog that implements the SAME interface is an example of:',
                        'correct' => 'Decorator pattern',
                        'distractors' => ['Adapter pattern', 'Factory pattern'],
                        'explanation' => 'A Decorator implements the same contract as the wrapped object to layer behaviour like caching.',
                    ],
                ),
            ],
            [
                'slug' => 'behavioral-patterns-strategy-observer',
                'title' => 'Behavioral Patterns: Strategy & Observer',
                'lesson_title' => 'Behavioral Patterns: Strategy and Observer',
                'description' => 'Swap algorithms cleanly with Strategy and decouple side effects with Observer events.',
                'subject' => 'Object-Oriented Programming',
                'category' => 'architecture-patterns',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Clean communication between objects',
                    'Behavioral patterns govern how objects collaborate. <strong>Strategy</strong> swaps interchangeable algorithms cleanly, while <strong>Observer</strong> broadcasts events so unrelated listeners can react without coupling back to the publisher.',
                    '/images/lessons/oop-design/behavioral-patterns.svg',
                    'Comparison of Strategy Pattern (swappable algorithms) and Observer Pattern (event pub/sub)',
                    'Use Strategy for "choose one algorithm"; use Observer for "notify zero or more independent listeners".',
                    [
                        [
                            'heading' => 'Events in practice',
                            'body' => 'When a student finishes a course, firing a <code>CourseCompleted</code> event lets one listener issue a certificate, another award XP, and another send a congratulatory email — without the lesson controller knowing about any of them.',
                        ],
                    ],
                    'Keep event listeners idempotent and independent so adding or removing one reaction never breaks another.',
                    [
                        'Strategy encapsulates interchangeable algorithms behind one interface.',
                        'Observer decouples event publishers from downstream side effects.',
                        'Laravel Events & Listeners are a built-in Observer implementation.',
                    ],
                ),
                'objectives' => [
                    'Extract interchangeable algorithms into Strategy classes.',
                    'Decouple secondary side effects using Observer / domain events.',
                    'Choose clearly between Strategy and Observer.',
                ],
                'key_takeaways' => [
                    'Strategy swaps one algorithm for another at runtime.',
                    'Observer broadcasts one event to many independent subscribers.',
                    'Avoid deeply chained events that obscure control flow.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['When should you use the Strategy pattern?', 'When a task can be performed using multiple interchangeable algorithms (such as grading formulas or shipping calculators).'],
                        ['How does the Observer pattern reduce coupling?', 'The publisher emits an event without knowing which or how many listeners will react to it.'],
                        ['What Laravel feature implements the Observer pattern?', 'Events and Listeners (as well as Eloquent Model Observers).'],
                    ],
                    [
                        'front' => 'Issuing a certificate, awarding XP, and sending an email when a CourseCompleted event fires uses which pattern?',
                        'correct' => 'Observer pattern',
                        'distractors' => ['Builder pattern', 'Adapter pattern'],
                        'explanation' => 'Observer (pub/sub) lets multiple independent listeners react to a single domain event.',
                    ],
                ),
            ],
            [
                'slug' => 'error-handling-and-invariants',
                'title' => 'Error Handling & Domain Invariants',
                'lesson_title' => 'Defensive OOP: Exceptions, Validation, and Invariants',
                'description' => 'Fail fast at boundaries, throw meaningful domain exceptions, and avoid silent failures.',
                'subject' => 'Object-Oriented Programming',
                'category' => 'architecture-patterns',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Fail fast, fail loudly, recover cleanly',
                    'Silent failures (returning <code>false</code> or swallowing exceptions in an empty <code>catch</code> block) hide bugs until data is already corrupted. Validate untrusted input at the boundary and throw explicit domain exceptions when business rules are violated.',
                    '/images/lessons/oop-design/error-handling-invariants.svg',
                    'Four-stage error handling pipeline: Boundary Check, Domain Guard, Typed DomainException, and Clean UI Translation',
                    'Use exceptions for rule violations and unexpected failures; use nullable returns for normal "not found" lookups.',
                    [
                        [
                            'heading' => 'Never swallow exceptions silently',
                            'body' => 'An empty <code>catch (Throwable $e) {}</code> hides outages and makes debugging impossible. Either handle the specific exception meaningfully, log it with context, or let the global exception handler translate it.',
                        ],
                    ],
                    'Catch specific exception types you actually know how to recover from — let unexpected errors surface to monitoring.',
                    [
                        'Validate untrusted inputs at the entry boundary (Form Requests / DTOs).',
                        'Throw specific domain exceptions when invariants are violated.',
                        'Never swallow exceptions in empty catch blocks.',
                    ],
                ),
                'objectives' => [
                    'Separate input validation from domain invariant enforcement.',
                    'Choose between nullable returns and typed domain exceptions.',
                    'Avoid silent exception swallowing and overly broad catches.',
                ],
                'key_takeaways' => [
                    'Fail fast before corrupting database state.',
                    'Typed domain exceptions communicate exact failure reasons.',
                    'Translate technical errors into clean user messages at the boundary.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Why is an empty catch (Throwable $e) {} block dangerous?', 'It silently hides real bugs and data corruption, making production incidents nearly impossible to diagnose.'],
                        ['When is returning null better than throwing an exception?', 'When absence is a normal, expected outcome (such as searching for an optional record by slug).'],
                        ['Where should user input validation happen first?', 'At the application boundary (such as a Form Request or controller validator) before entering core domain services.'],
                    ],
                    [
                        'front' => 'What should a domain method do when a caller violates a critical business invariant (e.g. withdrawing negative money)?',
                        'correct' => 'Fail fast by throwing a specific domain exception',
                        'distractors' => ['Silently ignore the call and return true', 'Corrupt the balance and log later'],
                        'explanation' => 'Failing fast with a typed exception protects invariants and immediately surfaces invalid calls.',
                    ],
                ),
            ],
            [
                'slug' => 'unit-testing-and-mocking-oop',
                'title' => 'Unit Testing & Mocking OOP',
                'lesson_title' => 'Testing OOP Code: Arrange-Act-Assert, Fakes, Stubs, and Mocks',
                'description' => 'Write fast, resilient tests against public behaviour using fakes, stubs, and focused mocks.',
                'subject' => 'Object-Oriented Programming',
                'category' => 'architecture-patterns',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Test behaviour, not private internals',
                    'Good OOP design makes testing effortless: injected interfaces let you swap out slow network or disk calls with lightweight in-memory fakes. Tests should assert observable outcomes through public methods so refactoring internals does not break your test suite.',
                    '/images/lessons/oop-design/unit-testing-mocking.svg',
                    'Four-card reference for Arrange-Act-Assert, Fakes, Stubs, and Mocks',
                    'Prefer real collaborators and in-memory Fakes over heavy mocks that lock tests to internal call counts.',
                    [
                        [
                            'heading' => 'Fakes vs. stubs vs. mocks',
                            'body' => 'A <strong>Fake</strong> is a working lightweight substitute (like <code>Storage::fake("public")</code>). A <strong>Stub</strong> supplies canned input data. A <strong>Mock</strong> asserts that an outbound side effect (like sending an email) was triggered.',
                        ],
                    ],
                    'If refactoring a private helper method breaks ten unit tests even though behaviour is unchanged, those tests are over-mocked.',
                    [
                        'Structure tests cleanly with Arrange → Act → Assert.',
                        'Test public behaviour and outcomes, not private method calls.',
                        'Prefer in-memory Fakes over brittle interaction mocks.',
                    ],
                ),
                'objectives' => [
                    'Write readable Arrange–Act–Assert tests for OOP classes.',
                    'Distinguish Fakes, Stubs, and Mocks and pick the lightest option.',
                    'Avoid brittle tests coupled to private implementation details.',
                ],
                'key_takeaways' => [
                    'Clean dependency injection makes unit testing trivial.',
                    'Fakes test realistic behaviour without slow external I/O.',
                    'Assert observable state and outputs rather than internal wiring.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['What is the difference between a Fake and a Mock?', 'A Fake is a working lightweight implementation (e.g. in-memory storage); a Mock verifies that specific outbound method calls occurred.'],
                        ['Why should tests assert public behaviour rather than private helper calls?', 'Testing public outcomes lets you refactor internal implementations safely without breaking valid tests.'],
                        ['What are the three steps of the AAA test structure?', 'Arrange (set up state), Act (invoke the behaviour), and Assert (verify the outcome).'],
                    ],
                    [
                        'front' => 'In Laravel, calling Storage::fake("public") in a test provides which kind of test double?',
                        'correct' => 'A Fake',
                        'distractors' => ['A Production Singleton', 'A Database Trigger'],
                        'explanation' => 'Storage::fake() supplies a real working temporary filesystem double isolated to the test.',
                    ],
                ),
            ],
        ];
    }
}
