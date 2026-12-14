<?php

namespace Database\Seeders\Curriculum;

class WebDevelopmentCurriculum extends CourseCurriculum
{
    public function course(): array
    {
        return [
            'name' => 'Web Development Foundations',
            'description' => 'Build accessible, secure, and fast web interfaces: HTTP, semantic HTML, CSS layout, JavaScript, APIs, components, security, performance, testing, and delivery.',
            'module_title' => 'Web Application Foundations',
            'module_description' => 'Twelve lessons from the browser request lifecycle through semantic HTML, CSS, JavaScript, APIs, security, performance, testing, and deployment.',
            'learner_badge_name' => 'Web Development Practitioner',
            'learner_badge_description' => 'Completed all 12 lessons in Web Development Foundations.',
        ];
    }

    public function categories(): array
    {
        return [
            [
                'name' => 'Web Foundations',
                'slug' => 'web-foundations',
                'description' => 'HTTP, DNS, browsers, and request lifecycles.',
                'sort_order' => 1,
            ],
            [
                'name' => 'Interfaces & CSS',
                'slug' => 'web-interfaces',
                'description' => 'Semantic HTML, cascade, layout, responsiveness, and accessibility.',
                'sort_order' => 2,
            ],
            [
                'name' => 'JavaScript & APIs',
                'slug' => 'web-javascript',
                'description' => 'Language fundamentals, DOM, async work, and component state.',
                'sort_order' => 3,
            ],
            [
                'name' => 'Delivery & Security',
                'slug' => 'web-delivery',
                'description' => 'Web security, performance, testing, deployment, and observability.',
                'sort_order' => 4,
            ],
        ];
    }

    public function topics(): array
    {
        return [
            $this->topic(
                slug: 'how-the-web-works',
                title: 'How the Web Works',
                lessonTitle: 'HTTP, DNS, and the Browser Request Lifecycle',
                description: 'Trace a URL from resolution to rendered pixels.',
                subject: 'Web',
                category: 'web-foundations',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'A page is a sequence of network decisions',
                introParagraph: 'Typing a URL triggers DNS resolution, a TCP and TLS handshake, an HTTP request, and a rendering pipeline. Understanding the sequence explains most performance and debugging problems.',
                imageSrc: '/images/lessons/web-development/how-the-web-works.svg',
                imageAlt: 'Diagram of DNS, TCP, TLS, HTTP request, and browser rendering',
                imageCaption: 'Each stage adds latency and a possible failure point.',
                sections: [
                    [
                        'heading' => 'DNS and connection setup',
                        'body' => 'DNS maps a hostname to an IP address through recursive resolvers and cached records. The browser then opens a TCP connection and negotiates TLS, verifying the certificate chain and hostname. Connection reuse through HTTP/2 or HTTP/3 avoids repeating this work, while DNS and TLS latency still dominate first visits.',
                    ],
                    [
                        'heading' => 'Requests, responses, and caching',
                        'body' => 'An HTTP request carries a method, path, headers, and optional body. The response includes a status code, headers, and content. Caches use validators such as ETag and Cache-Control to avoid transferring unchanged resources. Understand which layer caches a response before debugging stale content.',
                    ],
                    [
                        'heading' => 'The rendering pipeline',
                        'body' => 'The browser parses HTML into the DOM, CSS into the CSSOM, and combines them into a render tree. Layout calculates geometry, paint fills pixels, and compositing assembles layers. JavaScript can block parsing, and large layout changes force reflow. Measure with browser tooling rather than guessing.',
                    ],
                ],
                callout: 'The fastest request is the one the cache already answered.',
                objectives: ['Trace DNS, TLS, HTTP, and rendering stages', 'Interpret request and response headers', 'Use caching and resource hints deliberately'],
                takeaways: ['DNS and connection setup are part of page latency.', 'Cache-Control and validators determine reuse.', 'Rendering work is separate from network transfer.'],
                basicPairs: [
                    ['What does DNS resolve?', 'A hostname to one or more IP addresses.'],
                    ['What is the difference between Cache-Control no-cache and no-store?', 'No-cache allows storage but requires revalidation; no-store forbids storing the response.'],
                    ['Which browser stages follow DOM and CSSOM construction?', 'Render tree construction, layout, paint, and compositing.'],
                    ['Why can JavaScript block rendering?', 'A synchronous script can pause HTML parsing while it downloads and executes.'],
                ],
                mcq: [
                    'front' => 'What does DNS resolve?',
                    'correct' => 'A hostname to an IP address',
                    'distractors' => ['A URL to a status code', 'A certificate to a private key'],
                    'explanation' => 'DNS translates human-readable names into routable addresses.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the steps in one page load', '1 request → DNS, TCP, TLS, then the response', 'A cached DNS answer saves the first step'],
                    steps: [
                        'Resolve the name before you open a socket.',
                        'Check the HTTP status before the body.',
                        'Read the cache headers on repeat loads.',
                        'Follow one request in the network panel.',
                    ],
                    pair: [
                        'avoid' => 'A blank page debugged from the body styles.',
                        'prefer' => 'The status code and the failing layer checked first.',
                    ],
                    tip: 'A 304 response means the cache served the file without downloading it.',
                    glossary: [
                        'DNS' => 'The service that maps a name to an address.',
                        'TLS' => 'The layer that encrypts the connection after TCP.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'semantic-html-and-structure',
                title: 'Semantic HTML & Structure',
                lessonTitle: 'Semantic HTML, Forms, and Accessible Document Structure',
                description: 'Build documents that browsers, assistive technology, and search engines understand.',
                subject: 'Web',
                category: 'web-interfaces',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'HTML is the interface contract',
                introParagraph: 'Semantic elements describe meaning, not appearance. Correct landmarks, headings, labels, and form controls make a page navigable before CSS or JavaScript is involved.',
                imageSrc: '/images/lessons/web-development/semantic-html.svg',
                imageAlt: 'Diagram of landmarks, heading hierarchy, forms, and accessible names',
                imageCaption: 'Meaningful elements provide structure that assistive technology can expose.',
                sections: [
                    [
                        'heading' => 'Landmarks and headings',
                        'body' => 'Use <code>header</code>, <code>nav</code>, <code>main</code>, <code>aside</code>, and <code>footer</code> to expose page regions. Keep one main landmark and a logical heading hierarchy. Headings are navigation, not font sizes; skip levels only when the document structure genuinely changes.',
                    ],
                    [
                        'heading' => 'Forms and labels',
                        'body' => 'Every input needs a programmatically associated label. Use the correct input type, name, autocomplete, and constraint attributes. Group related controls with <code>fieldset</code> and <code>legend</code>. Error messages must be announced and tied to the field, not conveyed by colour alone.',
                    ],
                    [
                        'heading' => 'Accessible names and media',
                        'body' => 'Buttons need discernible text; icon-only controls need an accessible name. Images need meaningful alt text or an empty alt when decorative. Tables need captions and header cells. Prefer native elements over ARIA recreations, because native semantics include keyboard and assistive behaviour for free.',
                    ],
                ],
                callout: 'No ARIA is better than bad ARIA.',
                objectives: ['Structure pages with landmarks and headings', 'Create labelled, accessible forms', 'Choose native semantics before ARIA'],
                takeaways: ['Semantic HTML is the foundation of accessibility.', 'Labels and error associations are not optional.', 'Decorative images should have empty alt text.'],
                basicPairs: [
                    ['When should an image have empty alt text?', 'When it is decorative and adds no information beyond surrounding content.'],
                    ['Why is a placeholder not a label?', 'It disappears on input and is not reliably announced as the control\'s accessible name.'],
                    ['What is the benefit of native elements over ARIA?', 'They include built-in keyboard, focus, and semantic behaviour that custom widgets must recreate.'],
                    ['How many main landmarks should a page have?', 'One visible main landmark that contains the primary content.'],
                ],
                mcq: [
                    'front' => 'What is the best accessible name for a form input?',
                    'correct' => 'A properly associated label element',
                    'distractors' => ['Placeholder text only', 'A nearby heading'],
                    'explanation' => 'Labels remain visible and are programmatically associated with the control.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the tabs before you submit', '12 fields with no label → 12 guesses for screen readers', '1 label per field → 0'],
                    steps: [
                        'Use one heading level order that matches the outline.',
                        'Give every control a visible label.',
                        'Check contrast before you check beauty.',
                        'Tab through the page with the keyboard only.',
                    ],
                    pair: [
                        'avoid' => 'A placeholder used as the only label.',
                        'prefer' => 'A label element tied to the control with for.',
                    ],
                    tip: 'If the Tab key cannot reach it, a keyboard user cannot use it.',
                    glossary: [
                        'Landmark' => 'A region such as nav or main that a reader can jump to.',
                        'Focus order' => 'The sequence Tab moves through the controls.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'css-cascade-and-layout',
                title: 'CSS Cascade & Layout',
                lessonTitle: 'CSS Cascade, Box Model, Flexbox, and Grid',
                description: 'Build layouts from a clear understanding of the cascade and formatting contexts.',
                subject: 'Web',
                category: 'web-interfaces',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Layout is a system, not a pile of properties',
                introParagraph: 'The cascade decides which declaration wins, the box model determines size, and flexbox or grid arranges children. Debugging starts by identifying which of these layers is responsible.',
                imageSrc: '/images/lessons/web-development/css-layout.svg',
                imageAlt: 'Diagram of cascade specificity, box model, flexbox, and grid',
                imageCaption: 'Cascade resolves values; layout algorithms arrange boxes.',
                sections: [
                    [
                        'heading' => 'Cascade, specificity, and inheritance',
                        'body' => 'Declarations compete by origin, importance, specificity, and source order. Inline styles outrank author selectors, and <code>!important</code> changes the cascade rather than fixing architecture. Custom properties inherit and can be scoped. Keep selectors shallow and use layers to control large stylesheets.',
                    ],
                    [
                        'heading' => 'The box model',
                        'body' => 'Every element is a content box with padding, border, and margin. <code>box-sizing: border-box</code> makes width include padding and border, which simplifies sizing. Margins can collapse vertically in normal flow. Overflow, min/max sizes, and intrinsic sizing decide how content constrains the box.',
                    ],
                    [
                        'heading' => 'Flexbox and grid',
                        'body' => 'Flexbox distributes items along one axis and excels at component alignment. Grid defines rows and columns for two-dimensional page layout. Both respect writing modes and gaps. Choose based on the relationship between items, not on which one feels newer.',
                    ],
                ],
                callout: 'If the layout fights back, the formatting context is wrong.',
                objectives: ['Resolve competing declarations through the cascade', 'Calculate element size with the box model', 'Choose flexbox or grid for a layout problem'],
                takeaways: ['Specificity is a tool for control, not a score to maximize.', 'Border-box sizing makes component dimensions predictable.', 'Grid handles two dimensions; flexbox handles distribution along one.'],
                basicPairs: [
                    ['What does box-sizing: border-box change?', 'Width and height include padding and border rather than only the content box.'],
                    ['When is grid a better choice than flexbox?', 'When both rows and columns must be controlled together in two dimensions.'],
                    ['Why prefer CSS layers?', 'They establish explicit cascade order for large stylesheets without escalating specificity.'],
                    ['What causes margin collapsing?', 'Adjacent vertical margins in normal flow can combine into a single margin.'],
                ],
                mcq: [
                    'front' => 'What does box-sizing: border-box include in width?',
                    'correct' => 'Content, padding, and border',
                    'distractors' => ['Content only', 'Content and margin'],
                    'explanation' => 'Border-box sizing makes the declared width include padding and border.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the columns before you float anything', '12 columns at 8.33% each → a full row', 'A card 20% wider than planned breaks the row'],
                    steps: [
                        'Set border-box globally before you size.',
                        'Lay out with flex or grid, not floats.',
                        'Give the flex container a gap, not margins.',
                        'Test at the smallest width you support.',
                    ],
                    pair: [
                        'avoid' => 'A width of 100% plus padding in content-box.',
                        'prefer' => 'Border-box so the width includes padding and border.',
                    ],
                    tip: 'Most layout surprises trace back to the box sizing value.',
                    glossary: [
                        'Cascade' => 'The rules that decide which style wins.',
                        'Border-box' => 'Sizing where width includes padding and border.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'responsive-and-accessible-design',
                title: 'Responsive & Accessible Design',
                lessonTitle: 'Responsive Design, Motion, and Inclusive Interfaces',
                description: 'Design interfaces that work across input methods, viewports, and abilities.',
                subject: 'Web',
                category: 'web-interfaces',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'There is no standard user',
                introParagraph: 'Responsive design is more than shrinking a desktop layout. It means adapting to viewport, input method, text size, motion preferences, and assistive technology.',
                imageSrc: '/images/lessons/web-development/responsive-accessibility.svg',
                imageAlt: 'Diagram of breakpoints, fluid type, focus states, and reduced motion',
                imageCaption: 'Fluid layouts, visible focus, and motion preferences make interfaces inclusive.',
                sections: [
                    [
                        'heading' => 'Fluid layout and breakpoints',
                        'body' => 'Start with a single-column, content-first layout and enhance at breakpoints where the content needs it. Use relative units, min/max functions, and container queries for component-level adaptation. Test at 320 CSS pixels and with 200 percent zoom, not only at common device widths.',
                    ],
                    [
                        'heading' => 'Keyboard and focus',
                        'body' => 'Every interactive element must be reachable and operable by keyboard. Never remove focus outlines without a visible replacement. Manage focus when opening dialogs or changing routes. Skip links and logical tab order reduce the cost of navigation for keyboard and screen-reader users.',
                    ],
                    [
                        'heading' => 'Motion, contrast, and preferences',
                        'body' => 'Respect <code>prefers-reduced-motion</code> and avoid parallax or autoplay that cannot be paused. Text and meaningful graphics need sufficient contrast. Support dark mode and forced colours without losing boundaries. Test with real assistive technology when possible, not only automated scanners.',
                    ],
                ],
                callout: 'Accessibility is a baseline, not a post-launch ticket.',
                objectives: ['Build fluid layouts with content-driven breakpoints', 'Ensure keyboard access and visible focus', 'Respect motion, contrast, and display preferences'],
                takeaways: ['Container queries adapt components to their own space.', 'Focus management is essential for dialogs and route changes.', 'Automated accessibility checks catch only a fraction of issues.'],
                basicPairs: [
                    ['Why test at 200 percent zoom?', 'It reveals layouts that break when users enlarge text and interface elements.'],
                    ['What does prefers-reduced-motion signal?', 'A user preference for less non-essential animation and motion.'],
                    ['Why must focus outlines remain visible?', 'Keyboard users need to know which control will receive input.'],
                    ['What is a container query?', 'A CSS query that adapts styles based on a component\'s container size rather than the viewport.'],
                ],
                mcq: [
                    'front' => 'What does prefers-reduced-motion indicate?',
                    'correct' => 'The user prefers less non-essential motion',
                    'distractors' => ['The device has no GPU', 'The browser blocks all CSS'],
                    'explanation' => 'It is a user preference that designs should honour for animation and transitions.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the break points before you design', '3 widths: 375 px, 768 px, 1,440 px → 3 layouts to test', '1 fixed desktop layout → broken on phones'],
                    steps: [
                        'Design mobile first at 360 px wide.',
                        'Add a break point when content needs room.',
                        'Respect the reduced-motion setting.',
                        'Test touch targets at 44 px or larger.',
                    ],
                    pair: [
                        'avoid' => 'A hover-only menu with no keyboard path.',
                        'prefer' => 'A menu that works with touch, mouse, and keyboard.',
                    ],
                    tip: 'A design that only works at one width works at none for long.',
                    glossary: [
                        'Break point' => 'A width where the layout changes on purpose.',
                        'Reduced motion' => 'A setting that cuts animation for the user.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'javascript-fundamentals',
                title: 'JavaScript Fundamentals',
                lessonTitle: 'JavaScript Types, Functions, Scope, and Modules',
                description: 'Use JavaScript\'s execution model without relying on coincidence.',
                subject: 'Web',
                category: 'web-javascript',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'JavaScript is single-threaded with an event loop',
                introParagraph: 'Synchronous code runs to completion, while callbacks, promises, and timers wait in queues. Understanding scope and coercion prevents a large class of browser bugs.',
                imageSrc: '/images/lessons/web-development/javascript-fundamentals.svg',
                imageAlt: 'Diagram of the call stack, event loop, task queues, and module scope',
                imageCaption: 'The event loop moves queued work onto the stack only when it is empty.',
                sections: [
                    [
                        'heading' => 'Types, coercion, and equality',
                        'body' => 'JavaScript has primitive types and objects. <code>typeof null</code> is a historical anomaly. Prefer strict equality and explicit conversions; loose equality performs surprising coercions. Immutable primitives are copied, while objects and arrays are passed by reference, so mutation is visible to every holder.',
                    ],
                    [
                        'heading' => 'Scope, closures, and modules',
                        'body' => '<code>let</code> and <code>const</code> are block-scoped; <code>var</code> is function-scoped and hoisted. Closures capture variables, not snapshots. ES modules have their own scope and are evaluated once. Keep side effects out of module top level so importing a module does not unexpectedly run application code.',
                    ],
                    [
                        'heading' => 'Functions and asynchronous order',
                        'body' => 'Functions are values and can be passed or returned. The call stack runs synchronously; promises and timers schedule work for later. Microtasks run before the next macrotask, which affects ordering. Do not block the main thread with long computations, because rendering and input handling share it.',
                    ],
                ],
                callout: 'The event loop does not make blocking code asynchronous.',
                objectives: ['Apply JavaScript types and equality correctly', 'Explain scope, closures, and module evaluation', 'Predict asynchronous execution order'],
                takeaways: ['Strict equality avoids coercion surprises.', 'Closures capture bindings, not copies.', 'Microtasks run before the next timer or render opportunity.'],
                basicPairs: [
                    ['What is the difference between let and var?', 'Let is block-scoped; var is function-scoped and hoisted with an initial undefined value.'],
                    ['What does a closure capture?', 'A reference to variables in its lexical environment, not a snapshot of their values.'],
                    ['Which runs first: a resolved promise callback or a setTimeout callback?', 'The promise callback, because microtasks run before the next macrotask.'],
                    ['Why avoid long synchronous work in the browser?', 'It blocks the main thread, delaying input handling, animation, and rendering.'],
                ],
                mcq: [
                    'front' => 'Which queue is processed first after the current stack empties?',
                    'correct' => 'The microtask queue',
                    'distractors' => ['The timer queue', 'The rendering queue'],
                    'explanation' => 'Promise callbacks are microtasks and run before the next macrotask such as a timer.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the scopes before you share', '5 nested functions → 5 scopes to reason about', '2 modules → 2 clear boundaries'],
                    steps: [
                        'Declare with let or const, never a bare name.',
                        'Split code into one module per concern.',
                        'Export the function, not the whole file.',
                        'Import only what the module needs.',
                    ],
                    pair: [
                        'avoid' => 'A var declared inside a block and read outside it.',
                        'prefer' => 'A let declared where it is used.',
                    ],
                    tip: 'A module that must be edited to add one feature is doing three jobs.',
                    glossary: [
                        'Scope' => 'The part of the code where a name is visible.',
                        'Closure' => 'A function that keeps a name from where it was defined.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'dom-events-and-forms',
                title: 'DOM, Events & Forms',
                lessonTitle: 'DOM Manipulation, Event Delegation, and Form Validation',
                description: 'Build interactive interfaces with predictable state and accessible feedback.',
                subject: 'Web',
                category: 'web-javascript',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'The DOM is a live tree',
                introParagraph: 'Browsers expose HTML as a mutable object tree. Efficient interfaces update the smallest necessary region and derive UI from state rather than scattering manual mutations.',
                imageSrc: '/images/lessons/web-development/dom-events.svg',
                imageAlt: 'Diagram of the DOM tree, event bubbling, delegation, and form validation',
                imageCaption: 'Events bubble from target to ancestors, enabling delegation at a stable parent.',
                sections: [
                    [
                        'heading' => 'Selecting and updating nodes',
                        'body' => 'Use <code>querySelector</code> and <code>querySelectorAll</code> for selection. Batch reads and writes to avoid layout thrashing. Prefer <code>textContent</code> for text and create elements with the DOM API when content is untrusted. Avoid <code>innerHTML</code> with user input because it creates an XSS path.',
                    ],
                    [
                        'heading' => 'Events and delegation',
                        'body' => 'Events propagate through capture, target, and bubble phases. A listener on a stable ancestor can handle events from many children through delegation. Use <code>preventDefault</code> only when you have implemented the expected behaviour, and stop propagation sparingly because it breaks other listeners.',
                    ],
                    [
                        'heading' => 'Forms and validation',
                        'body' => 'Use native form controls and constraint validation first. Validate on the client for feedback and on the server for trust. Show errors next to fields and associate them with <code>aria-describedby</code>. Disable submit buttons only with a clear reason, and preserve user input after failed submissions.',
                    ],
                ],
                callout: 'Client-side validation is UX; server-side validation is security.',
                objectives: ['Manipulate the DOM without XSS or layout thrash', 'Use event delegation and propagation correctly', 'Build accessible forms with layered validation'],
                takeaways: ['Never inject untrusted strings as HTML.', 'Delegation reduces listeners and survives rerenders.', 'Native validation covers more than most custom widgets.'],
                basicPairs: [
                    ['Why avoid innerHTML with user input?', 'It can execute injected markup and scripts, creating cross-site scripting vulnerabilities.'],
                    ['What is event delegation?', 'Attaching one listener to an ancestor that handles events from matching descendants through bubbling.'],
                    ['What does preventDefault do?', 'Cancels the browser\'s default action for the event, such as form submission or link navigation.'],
                    ['Where must validation be enforced?', 'On the server, because client-side checks can be bypassed.'],
                ],
                mcq: [
                    'front' => 'Why is event delegation useful?',
                    'correct' => 'One ancestor listener can handle events from many current and future children',
                    'distractors' => ['It prevents events from bubbling to ancestor elements', 'It replaces server-side validation'],
                    'explanation' => 'Delegation exploits bubbling and avoids attaching listeners to every child.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the listeners before you delegate', '1,000 rows with a listener each → 1,000 listeners', '1 listener on the parent → 1'],
                    steps: [
                        'Find the shared parent for repeated items.',
                        'Attach one listener to that parent.',
                        'Check the event target inside the handler.',
                        'Validate the form before you submit it.',
                    ],
                    pair: [
                        'avoid' => 'A new listener added on every render.',
                        'prefer' => 'One delegated listener that survives re-renders.',
                    ],
                    tip: 'If the list changes, a delegated listener still works.',
                    glossary: [
                        'Delegation' => 'One parent listener handling events from its children.',
                        'Bubbling' => 'An event moving from the target up its parents.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'async-javascript-and-apis',
                title: 'Async JavaScript & APIs',
                lessonTitle: 'Promises, Async/Await, Fetch, and API Integration',
                description: 'Coordinate network work without blocking the interface.',
                subject: 'Web',
                category: 'web-javascript',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Network calls are asynchronous by default',
                introParagraph: 'Promises represent future values, and async/await makes promise chains readable. Robust integration also requires timeouts, cancellation, and explicit handling of HTTP errors.',
                imageSrc: '/images/lessons/web-development/async-apis.svg',
                imageAlt: 'Diagram of promise states, async/await, fetch, and abort control',
                imageCaption: 'Promises settle once; cancellation prevents stale work from updating the UI.',
                sections: [
                    [
                        'heading' => 'Promises and async/await',
                        'body' => 'A promise is pending, fulfilled, or rejected, and it settles only once. <code>async</code> functions always return a promise; <code>await</code> suspends the function without blocking the thread. Use <code>try/catch</code> for rejected awaits, and run independent work concurrently with <code>Promise.all</code> when order does not matter.',
                    ],
                    [
                        'heading' => 'Fetch and HTTP errors',
                        'body' => '<code>fetch</code> rejects on network failure but resolves for HTTP error statuses. Check <code>response.ok</code> explicitly, then parse the body once. Set an abort signal for timeouts and component unmounts. Treat JSON as untrusted and validate the shape before rendering.',
                    ],
                    [
                        'heading' => 'Loading, error, and empty states',
                        'body' => 'Every remote dependency needs loading, success, empty, and error states. Prevent race conditions by ignoring stale responses or aborting prior requests. Show retries only for transient failures, and never expose raw server errors to users. Cache stable data deliberately.',
                    ],
                ],
                callout: 'A resolved fetch is not a successful request.',
                objectives: ['Write readable promise and async/await code', 'Check HTTP status and parse responses safely', 'Handle cancellation, races, and UI states'],
                takeaways: ['fetch resolves on 4xx and 5xx responses.', 'AbortController prevents stale updates and wasted work.', 'Every async view needs explicit loading and error states.'],
                basicPairs: [
                    ['Does fetch reject on a 404 response?', 'No. It resolves with response.ok false; network failures reject instead.'],
                    ['What does AbortController do?', 'Cancels an in-flight request through its signal, often on timeout or unmount.'],
                    ['When should Promise.all be used?', 'When independent asynchronous tasks can run concurrently and all results are required.'],
                    ['How do you prevent a stale response from overwriting newer data?', 'Track a request identifier or abort the previous request before starting another.'],
                ],
                mcq: [
                    'front' => 'What happens when fetch receives a 500 response?',
                    'correct' => 'The promise resolves with response.ok false',
                    'distractors' => ['The promise always rejects', 'The browser retries automatically'],
                    'explanation' => 'HTTP error statuses are still responses; network failures cause rejection.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the wait before you fetch twice', '1 slow API → a spinner on every page using it', '1 cache → the second page loads at once'],
                    steps: [
                        'Check response.ok before you parse the body.',
                        'Give every request a user-visible state.',
                        'Abort the request when the component unmounts.',
                        'Retry only on network failure or 5xx.',
                    ],
                    pair: [
                        'avoid' => 'A .json() call on an error page treated as data.',
                        'prefer' => 'A status check that rejects before parsing.',
                    ],
                    tip: 'Fetch rejects on network failure, not on a 404 status.',
                    glossary: [
                        'Promise' => 'An object that will hold a result or an error.',
                        'Microtask' => 'A queued job that runs before the next timer.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'components-and-state',
                title: 'Components & State',
                lessonTitle: 'Component Architecture, State, and Rendering',
                description: 'Keep interface state predictable as an application grows.',
                subject: 'Web',
                category: 'web-javascript',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'State is the source of truth',
                introParagraph: 'A component maps state to UI. When state is duplicated or derived inconsistently, rendering bugs become inevitable. Centralize what must stay in sync and derive the rest.',
                imageSrc: '/images/lessons/web-development/components-state.svg',
                imageAlt: 'Diagram of component tree, local state, shared state, and unidirectional data flow',
                imageCaption: 'Data flows down; events flow up; derived values are computed, not stored twice.',
                sections: [
                    [
                        'heading' => 'Components and composition',
                        'body' => 'A component should have one clear responsibility and a stable interface. Prefer composition over inheritance. Props are inputs; events or callbacks are outputs. Keep presentation separate from data fetching where possible so components are easier to test and reuse.',
                    ],
                    [
                        'heading' => 'Local versus shared state',
                        'body' => 'Keep state as close as possible to where it is used. Lift it only when siblings must share it. Global stores suit cross-cutting concerns such as session and theme, not every form field. Derive computed values from source state instead of storing duplicates that can drift.',
                    ],
                    [
                        'heading' => 'Rendering and reconciliation',
                        'body' => 'UI frameworks compare previous and next descriptions of the interface and update the DOM. Stable keys preserve identity in lists. Side effects belong in lifecycle or effect hooks with correct dependencies. Profile before optimizing, because unnecessary rerenders are often cheaper than complex memoization.',
                    ],
                ],
                callout: 'If two pieces of state must always match, one of them is not state.',
                objectives: ['Design composable components with clear interfaces', 'Choose local or shared state deliberately', 'Preserve identity and manage rendering effects'],
                takeaways: ['Colocate state with its consumers.', 'Derived values should not be duplicated as state.', 'Stable list keys prevent identity and focus bugs.'],
                basicPairs: [
                    ['When should state be lifted?', 'When multiple components need to read or update the same value.'],
                    ['Why are array indexes risky as list keys?', 'Reordering or removing items can associate state with the wrong element.'],
                    ['What is derived state?', 'A value computed from existing state rather than stored and synchronized separately.'],
                    ['Where should data fetching live?', 'Often in a container, loader, or server layer so presentational components remain pure and testable.'],
                ],
                mcq: [
                    'front' => 'Why are stable keys important in rendered lists?',
                    'correct' => 'They preserve component identity across updates',
                    'distractors' => ['They improve CSS specificity', 'They encrypt list data'],
                    'explanation' => 'Keys let the renderer match items correctly when lists change.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the screens before you share state', '1 counter owned by 5 components → 5 copies to keep in sync', '1 store at the top → 1 source of truth'],
                    steps: [
                        'Keep state where the fewest components need it.',
                        'Pass data down and events up.',
                        'Give list items a stable key.',
                        'Derive a value instead of storing a copy.',
                    ],
                    pair: [
                        'avoid' => 'A list keyed by its changing index.',
                        'prefer' => 'A list keyed by a stable id.',
                    ],
                    tip: 'If two components show the same number, they should read one store.',
                    glossary: [
                        'State' => 'The data a component renders from.',
                        'Key' => 'A stable identity that lets a renderer match list items.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'web-security',
                title: 'Web Security',
                lessonTitle: 'XSS, CSRF, Injection, and Browser Security Controls',
                description: 'Defend the browser boundary with layered controls.',
                subject: 'Web',
                category: 'web-delivery',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'The browser is an untrusted execution environment',
                introParagraph: 'Users control everything sent to the browser. Security depends on escaping output, validating input, scoping cookies, and limiting what a compromised page can do.',
                imageSrc: '/images/lessons/web-development/web-security.svg',
                imageAlt: 'Diagram of XSS, CSRF, content security policy, and cookie attributes',
                imageCaption: 'Output encoding and browser isolation contain injected content.',
                sections: [
                    [
                        'heading' => 'Cross-site scripting',
                        'body' => 'XSS executes attacker-controlled script in a trusted origin. Prevent it by encoding output for the correct context, avoiding unsafe HTML injection, and using a strict Content Security Policy. DOM APIs such as <code>textContent</code> are safer than string-built HTML. Sanitize rich text with a maintained library when HTML is required.',
                    ],
                    [
                        'heading' => 'CSRF and cookies',
                        'body' => 'Cross-site request forgery tricks a logged-in browser into sending an unwanted request. Use SameSite cookies, CSRF tokens for state-changing requests, and origin checks. Mark cookies HttpOnly and Secure, and scope them narrowly. Do not rely on custom headers alone as CSRF defence.',
                    ],
                    [
                        'heading' => 'Injection and browser isolation',
                        'body' => 'SQL, command, and template injection occur when data is interpreted as code. Use parameterized queries and context-aware templating. Set CSP, HSTS, and appropriate CORS instead of wildcard access. Dependencies are part of the attack surface, so pin and audit them.',
                    ],
                ],
                callout: 'Encode for the context you are writing into.',
                objectives: ['Prevent XSS with encoding and CSP', 'Defend state-changing requests against CSRF', 'Apply browser headers and dependency hygiene'],
                takeaways: ['Input validation alone does not stop XSS.', 'SameSite and CSRF tokens solve different parts of the problem.', 'CORS is a browser relaxation mechanism, not authentication.'],
                basicPairs: [
                    ['What is the primary defence against XSS?', 'Context-aware output encoding, supported by a restrictive Content Security Policy.'],
                    ['What does the HttpOnly cookie attribute do?', 'Prevents JavaScript from reading the cookie, reducing the impact of XSS.'],
                    ['Why use CSRF tokens?', 'They prove a state-changing request originated from the application\'s own page.'],
                    ['What does CORS control?', 'Whether a browser allows a cross-origin page to read a response.'],
                ],
                mcq: [
                    'front' => 'What is the primary defence against XSS?',
                    'correct' => 'Context-aware output encoding',
                    'distractors' => ['CORS headers', 'Longer session timeouts'],
                    'explanation' => 'Encoding prevents untrusted data from being interpreted as executable markup.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the inputs before you render', '10 fields rendered raw → 10 chances for script injection', '1 encoder for all output → 0'],
                    steps: [
                        'Encode every value for the context it lands in.',
                        'Bind query parameters instead of joining text.',
                        'Add a CSP header that limits script sources.',
                        'Use a token on every state-changing form.',
                    ],
                    pair: [
                        'avoid' => 'User text inserted with innerHTML.',
                        'prefer' => 'User text set as text content.',
                    ],
                    tip: 'Escaping at output covers every context; filtering input alone does not.',
                    glossary: [
                        'XSS' => 'Script from untrusted input that runs in a user browser.',
                        'CSP' => 'A header that restricts where scripts may load from.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'performance-and-core-web-vitals',
                title: 'Web Performance',
                lessonTitle: 'Core Web Vitals, Critical Rendering, and Optimization',
                description: 'Measure and improve the experience users actually feel.',
                subject: 'Web',
                category: 'web-delivery',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Performance is a user-experience metric',
                introParagraph: 'LCP measures loading, INP measures responsiveness, and CLS measures visual stability. Optimizing without field data often improves the wrong thing.',
                imageSrc: '/images/lessons/web-development/performance-vitals.svg',
                imageAlt: 'Diagram of LCP, INP, CLS, network waterfalls, and rendering optimization',
                imageCaption: 'Field metrics reveal real-user experience across devices and networks.',
                sections: [
                    [
                        'heading' => 'Core Web Vitals',
                        'body' => 'Largest Contentful Paint reflects when the main content appears. Interaction to Next Paint captures responsiveness across interactions, and Cumulative Layout Shift measures unexpected movement. Use field data from real users and lab data for diagnosis; a good lab score does not guarantee a good field experience.',
                    ],
                    [
                        'heading' => 'Critical rendering path',
                        'body' => 'Reduce render-blocking CSS and JavaScript, preload critical assets, and defer non-critical scripts. Optimize images with correct dimensions and modern formats. Fonts need appropriate display behaviour and subsetting. Server response time and connection setup bound everything that follows.',
                    ],
                    [
                        'heading' => 'Runtime and delivery',
                        'body' => 'Code splitting reduces initial JavaScript, but too many small chunks add request overhead. Cache immutable assets with content hashes. Avoid long tasks that block input. Measure the impact of third-party scripts, which often dominate main-thread work and are outside your control.',
                    ],
                ],
                callout: 'If it is not measured in the field, it is not a performance win.',
                objectives: ['Interpret LCP, INP, and CLS', 'Optimize the critical rendering path', 'Reduce runtime and third-party main-thread cost'],
                takeaways: ['Field and lab data answer different questions.', 'Images and fonts are common LCP bottlenecks.', 'Third-party scripts consume the same main thread as your code.'],
                basicPairs: [
                    ['What does LCP measure?', 'When the largest visible content element is rendered.'],
                    ['What does CLS measure?', 'Unexpected layout shifts that move visible content.'],
                    ['Why set explicit image dimensions?', 'They reserve space and prevent layout shift while the image loads.'],
                    ['What is a long task?', 'Main-thread work lasting more than 50 milliseconds that can delay input response.'],
                ],
                mcq: [
                    'front' => 'Which metric measures visual stability?',
                    'correct' => 'Cumulative Layout Shift',
                    'distractors' => ['Largest Contentful Paint', 'Interaction to Next Paint'],
                    'explanation' => 'CLS quantifies unexpected movement of visible content.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the shift before you ship', '1 late image with no size → the page jumps once', 'Reserved sizes → no jump at all'],
                    steps: [
                        'Set width and height on every image.',
                        'Reserve space for ads and embeds.',
                        'Load fonts with a fallback that matches.',
                        'Measure LCP, INP, and CLS on a real device.',
                    ],
                    pair: [
                        'avoid' => 'A hero image sized only by CSS after load.',
                        'prefer' => 'Width and height attributes that reserve the space.',
                    ],
                    tip: 'CLS punishes content that moves after the user starts reading.',
                    glossary: [
                        'LCP' => 'The time the largest visible content finishes loading.',
                        'CLS' => 'A score for unexpected movement of visible content.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'testing-and-debugging',
                title: 'Testing & Debugging',
                lessonTitle: 'Browser Testing, Debugging, and Release Confidence',
                description: 'Find defects before users do and reproduce them when they occur.',
                subject: 'Web',
                category: 'web-delivery',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Debugging is a disciplined search',
                introParagraph: 'Reproduce the issue, observe the actual state, and narrow the cause. Browser developer tools and automated tests make that process faster and less speculative.',
                imageSrc: '/images/lessons/web-development/testing-debugging.svg',
                imageAlt: 'Diagram of unit, integration, end-to-end tests and browser developer tools',
                imageCaption: 'Tests prevent regressions; developer tools explain current behaviour.',
                sections: [
                    [
                        'heading' => 'The testing pyramid',
                        'body' => 'Unit tests cover pure logic, integration tests verify components with their boundaries, and a few end-to-end tests prove critical journeys. Test user-visible behaviour rather than implementation details. Keep tests deterministic by controlling time, network, and shared state.',
                    ],
                    [
                        'heading' => 'Browser debugging',
                        'body' => 'Use the elements panel for structure and styles, the console for runtime errors, the network panel for requests, and the performance panel for long tasks. Breakpoints and <code>debugger</code> statements reveal state at the failure point. Reproduce with cache disabled and the same viewport and user state as the report.',
                    ],
                    [
                        'heading' => 'Accessibility and cross-browser checks',
                        'body' => 'Automated accessibility tools catch obvious issues but not usability. Check keyboard flow, focus order, zoom, and screen-reader announcements. Test supported browsers and input methods, and monitor production errors with source maps so minified stacks remain actionable.',
                    ],
                ],
                callout: 'Fix the cause, then add the test that would have caught it.',
                objectives: ['Choose the right level for each test', 'Debug network, DOM, and performance issues', 'Verify accessibility and cross-browser behaviour'],
                takeaways: ['End-to-end tests are valuable but slow and brittle when overused.', 'Network and performance panels answer different questions.', 'A regression test should fail before the fix.'],
                basicPairs: [
                    ['Which test level is cheapest for pure logic?', 'Unit tests, because they run quickly and isolate the logic.'],
                    ['Why are source maps important in production?', 'They map minified code back to original sources so errors can be diagnosed.'],
                    ['What should a regression test do before the fix?', 'Fail, demonstrating that it reproduces the defect.'],
                    ['What can automated accessibility tools miss?', 'Keyboard flow, focus order, and the quality of screen-reader announcements.'],
                ],
                mcq: [
                    'front' => 'What should a regression test do before the fix is applied?',
                    'correct' => 'Fail, proving it reproduces the defect',
                    'distractors' => ['Pass, proving the code is stable', 'Skip automatically'],
                    'explanation' => 'A regression test must demonstrate the bug before it verifies the fix.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the manual checks before you automate', '20 checks by hand per release → 20 chances to skip one', '20 automated tests → the suite never forgets'],
                    steps: [
                        'Write the failing test against the bug first.',
                        'Fix until the test passes.',
                        'Run the full suite before you merge.',
                        'Name the test after the behaviour it proves.',
                    ],
                    pair: [
                        'avoid' => 'A fix verified only by clicking through once.',
                        'prefer' => 'A regression test that fails without the fix.',
                    ],
                    tip: 'A test that passes on the old code proves nothing.',
                    glossary: [
                        'Regression test' => 'A test that proves an old bug stays fixed.',
                        'Coverage' => 'The share of code a test suite runs.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'deployment-and-observability',
                title: 'Deployment & Observability',
                lessonTitle: 'Static Delivery, Caching, and Front-End Observability',
                description: 'Ship the front end with safe caching and real-user visibility.',
                subject: 'Web',
                category: 'web-delivery',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Delivery is part of the product',
                introParagraph: 'A front end is built, fingerprinted, cached, and served through a CDN. Observability closes the loop by showing whether real users can load and use it.',
                imageSrc: '/images/lessons/web-development/deployment-observability.svg',
                imageAlt: 'Diagram of build artifacts, CDN caching, deployment, and real-user monitoring',
                imageCaption: 'Content-hashed assets plus explicit cache policy make releases safe.',
                sections: [
                    [
                        'heading' => 'Builds and immutable assets',
                        'body' => 'Produce a deterministic build from a clean environment. Fingerprint filenames with content hashes and serve them with long-lived immutable caching. HTML must revalidate so users discover new asset references. Environment configuration belongs at build or runtime, never in committed secrets.',
                    ],
                    [
                        'heading' => 'CDN and cache invalidation',
                        'body' => 'A CDN caches content close to users. Understand which responses are public, private, or uncacheable. Purge selectively instead of invalidating everything. Compression, HTTP/2 or HTTP/3, and early hints reduce transfer cost. Verify headers in production because proxies may rewrite them.',
                    ],
                    [
                        'heading' => 'Real-user monitoring',
                        'body' => 'Collect Core Web Vitals and JavaScript errors from real sessions with sampling and privacy controls. Correlate releases with changes in error rate and performance. Alert on user-impacting regressions, and keep source maps and release identifiers available for diagnosis.',
                    ],
                ],
                callout: 'Hash the asset, revalidate the HTML.',
                objectives: ['Build and cache front-end assets safely', 'Configure CDN and invalidation behaviour', 'Monitor real-user performance and errors'],
                takeaways: ['Immutable caching requires content-hashed filenames.', 'HTML should not be cached as long as hashed assets.', 'Release markers turn monitoring into diagnosis.'],
                basicPairs: [
                    ['Why content-hash asset filenames?', 'The name changes when content changes, allowing safe long-lived immutable caching.'],
                    ['How long should hashed assets be cached?', 'For a long period, ideally a year, with immutable semantics.'],
                    ['Why must HTML revalidate?', 'It references the current asset hashes and must update when a release occurs.'],
                    ['What does real-user monitoring add?', 'Field data on performance and errors across actual devices, networks, and locations.'],
                ],
                mcq: [
                    'front' => 'Why content-hash static asset filenames?',
                    'correct' => 'To allow long-lived immutable caching safely',
                    'distractors' => ['To hide the file type', 'To reduce server CPU only'],
                    'explanation' => 'A changed hash produces a new URL, so caches never serve stale content.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the cache size before you fingerprint', '1 MB of assets cached forever → fast repeat loads', '1 stale file → a bug that no reload fixes'],
                    steps: [
                        'Fingerprint built files with a content hash.',
                        'Serve the entry page with no cache.',
                        'Serve fingerprinted files with a long cache.',
                        'Log the client errors a release raises.',
                    ],
                    pair: [
                        'avoid' => 'One long cache on the entry page.',
                        'prefer' => 'No cache on the page, long cache on hashed files.',
                    ],
                    tip: 'A changed hash gives a new URL, so the cache never serves stale assets.',
                    glossary: [
                        'Fingerprint' => 'A hash in a file name that changes with its content.',
                        'Cache header' => 'An instruction telling browsers how long to keep a file.',
                    ],
                ),
            ),
        ];
    }
}
