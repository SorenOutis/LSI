<?php

namespace Database\Seeders\Curriculum;

class WebDevelopmentCurriculum extends CourseCurriculum
{
    public function course(): array
    {
        return [
            'name' => 'Web Development Essentials',
            'description' => 'Master how the modern web works end to end — from HTTP, semantic HTML, and CSS Grid to the JavaScript event loop, REST APIs, performance, and browser security.',
            'module_title' => 'Modern Web Foundations',
            'module_description' => 'Twelve illustrated lessons pairing practical web engineering notes with flashcards.',
            'learner_badge_name' => 'Web Development Graduate',
            'learner_badge_description' => 'Completed all 12 lessons in Web Development Essentials.',
        ];
    }

    public function categories(): array
    {
        return [
            [
                'name' => 'Web & Frontend',
                'slug' => 'web-frontend',
                'description' => 'HTML, CSS layout, JavaScript runtime, DOM events and browser APIs.',
                'sort_order' => 7,
            ],
            [
                'name' => 'Web Architecture & APIs',
                'slug' => 'web-apis',
                'description' => 'HTTP, REST API design, authentication, performance and security headers.',
                'sort_order' => 8,
            ],
        ];
    }

    public function topics(): array
    {
        return [
            [
                'slug' => 'http-and-rest-fundamentals',
                'title' => 'HTTP & REST Fundamentals',
                'lesson_title' => 'HTTP: Methods, Headers, and Status Codes',
                'description' => 'Follow the stateless HTTP request–response lifecycle, verbs, and status code families.',
                'subject' => 'Web Development',
                'category' => 'web-apis',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Stateless requests and responses',
                    'Every web page load and API call is an HTTP exchange: a client sends a method, URL, headers, and optional body, and the server replies with a status code, headers, and payload. Because HTTP is stateless, each request must carry whatever context (such as a session cookie or token) the server needs.',
                    '/images/lessons/web-dev/http-rest.svg',
                    'HTTP request-response pipeline showing client request, router, controller, and HTTP status families',
                    'HTTP separates intent (method), target (URI), metadata (headers), and outcome (status code).',
                    [
                        [
                            'heading' => 'Methods and idempotency',
                            'body' => 'HTTP verbs signal intent and whether repeating a request is safe.',
                            'bullets' => [
                                '<strong>GET:</strong> read data without side effects (safe and idempotent).',
                                '<strong>POST:</strong> create a new resource or trigger a non-idempotent action.',
                                '<strong>PUT / PATCH:</strong> replace or partially update an existing resource.',
                                '<strong>DELETE:</strong> remove a resource.',
                            ],
                        ],
                        [
                            'heading' => 'Reading status code families',
                            'body' => 'The first digit immediately tells you what happened: <code>2xx</code> succeeded, <code>3xx</code> redirected, <code>4xx</code> means the client request was invalid or unauthorised, and <code>5xx</code> means the server failed.',
                        ],
                    ],
                    'Return 401 when the user is not authenticated, 403 when they lack permission, and 422 when validation fails.',
                    [
                        'HTTP is stateless; cookies or tokens carry identity across requests.',
                        'GET, PUT, and DELETE are idempotent; POST is not.',
                        'Status code families (2xx/3xx/4xx/5xx) communicate clear outcomes.',
                    ],
                ),
                'objectives' => [
                    'Trace the structure of an HTTP request and response.',
                    'Choose appropriate HTTP methods and explain idempotency.',
                    'Distinguish 2xx, 3xx, 4xx, and 5xx status code families.',
                ],
                'key_takeaways' => [
                    'HTTP exchanges carry method, path, headers, status, and body.',
                    '4xx codes point to client issues; 5xx codes point to server failures.',
                    'Idempotent methods can be safely retried without duplicate effects.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Why is HTTP described as a stateless protocol?', 'Each request is independent; the server does not remember prior requests unless state is sent via cookies, tokens, or URLs.'],
                        ['What is the difference between 401 Unauthorized and 403 Forbidden?', '401 means the client is not authenticated; 403 means the client is authenticated but lacks permission.'],
                        ['What does idempotency mean for an HTTP method?', 'Making the same request multiple times produces the same server state as making it once.'],
                    ],
                    [
                        'front' => 'Which HTTP status code family indicates a client-side validation or permission error?',
                        'correct' => '4xx',
                        'distractors' => ['2xx', '5xx'],
                        'explanation' => '4xx codes (such as 400, 401, 403, 404, 422) indicate client errors, while 5xx indicates server failures.',
                    ],
                ),
            ],
            [
                'slug' => 'semantic-html-and-accessibility',
                'title' => 'Semantic HTML & Accessibility',
                'lesson_title' => 'Semantic HTML: Landmarks, Forms, and Keyboard Access',
                'description' => 'Use native HTML landmarks, heading hierarchy, and accessible controls that work for everyone.',
                'subject' => 'Web Development',
                'category' => 'web-frontend',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Meaning over generic divs',
                    'Browsers build an accessibility tree directly from your HTML tags. Using <code>&lt;button&gt;</code>, <code>&lt;nav&gt;</code>, <code>&lt;main&gt;</code>, and <code>&lt;label&gt;</code> gives keyboard navigation, focus states, and screen-reader announcements automatically.',
                    '/images/lessons/web-dev/semantic-html-a11y.svg',
                    'Semantic HTML landmark hierarchy from header and nav through main, interactive form elements, and footer',
                    'Semantic landmarks let assistive technology jump straight to navigation, main content, or actions.',
                    [
                        [
                            'heading' => 'Buttons vs. links',
                            'body' => 'Use <code>&lt;a href="..."&gt;</code> when navigating to another URL, and <code>&lt;button type="button"&gt;</code> when triggering an in-page action. Never attach click handlers to plain <code>&lt;div&gt;</code> elements.',
                        ],
                        [
                            'heading' => 'Forms and alt text',
                            'body' => 'Pair every input with a visible <code>&lt;label for="..."&gt;</code> and give meaningful images concise <code>alt</code> text (or <code>alt=""</code> for purely decorative graphics).',
                        ],
                    ],
                    'The first rule of ARIA: if a native HTML element already has the behaviour you need, use it instead of bolting on roles.',
                    [
                        'Landmarks (<header>, <nav>, <main>, <footer>) structure the page.',
                        'Use <a> for navigation and <button> for actions.',
                        'Every form input needs an associated <label>.',
                    ],
                ),
                'objectives' => [
                    'Structure pages using semantic HTML landmarks and ordered headings.',
                    'Choose native <button> and <a> elements instead of clickable divs.',
                    'Write accessible form labels and meaningful image alt attributes.',
                ],
                'key_takeaways' => [
                    'Native HTML elements provide keyboard and screen-reader support out of the box.',
                    'Maintain one logical heading outline without skipping levels.',
                    'Use alt="" for decorative images and descriptive alt text for diagrams.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['When should you use <a> instead of <button>?', 'Use <a href> when navigating to a URL; use <button> when triggering an in-page action or form submission.'],
                        ['How should purely decorative images set their alt attribute?', 'Set alt="" so screen readers skip them instead of reading the filename.'],
                        ['Why is <label for="id"> better than using only a placeholder?', 'Placeholders disappear when typing and are not reliably announced as accessible field names.'],
                    ],
                    [
                        'front' => 'Which HTML element identifies the single primary content region of a page?',
                        'correct' => '<main>',
                        'distractors' => ['<div>', '<section>'],
                        'explanation' => '<main> defines the primary landmark so keyboard and screen-reader users can skip repeated navigation.',
                    ],
                ),
            ],
            [
                'slug' => 'css-box-model-and-cascade',
                'title' => 'CSS Box Model & Cascade',
                'lesson_title' => 'CSS Layout Basics: Box Model, Specificity, and Cascade',
                'description' => 'Predict exact element sizing with border-box and resolve conflicting styles using specificity.',
                'subject' => 'Web Development',
                'category' => 'web-frontend',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Every element is a rectangular box',
                    'From inside out, every CSS box consists of content, padding, border, and margin. With <code>box-sizing: border-box</code>, declared width and height include padding and border so layouts stay predictable.',
                    '/images/lessons/web-dev/css-box-cascade.svg',
                    'Comparison of the CSS box model layers and CSS selector specificity hierarchy',
                    'Understanding border-box and specificity removes guesswork when debugging layout spacing or overridden rules.',
                    [
                        [
                            'heading' => 'How the cascade picks a winner',
                            'body' => 'When multiple rules target the same property, CSS resolves them by origin/layer, selector specificity (ID > class > element), and finally source order.',
                        ],
                        [
                            'heading' => 'Keep specificity flat',
                            'body' => 'Prefer single classes and CSS custom properties over deeply nested selectors or <code>!important</code>, which makes styles fragile to override later.',
                        ],
                    ],
                    'If you reach for !important to win a CSS battle, check selector specificity first — flattening selectors is cleaner.',
                    [
                        'border-box includes padding and border inside width/height.',
                        'Specificity ranks inline > ID > class/attribute > element.',
                        'When specificity ties, the rule declared later wins.',
                    ],
                ),
                'objectives' => [
                    'Explain content, padding, border, and margin in the CSS box model.',
                    'Compare content-box and border-box sizing.',
                    'Predict which CSS rule wins using specificity and source order.',
                ],
                'key_takeaways' => [
                    'border-box prevents padding from unexpectedly expanding element widths.',
                    'Class selectors beat element selectors; IDs beat classes.',
                    'Flat specificity keeps stylesheets maintainable.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['What does box-sizing: border-box change?', 'It includes padding and border inside the element’s declared width and height instead of adding them on top.'],
                        ['Which has higher specificity: .card .title or #header?', '#header, because one ID selector outweighs any number of class selectors.'],
                        ['What breaks a tie when two CSS rules have identical specificity?', 'Source order: the declaration that appears later in the stylesheet wins.'],
                    ],
                    [
                        'front' => 'Which CSS box-model layer creates space INSIDE the border around the content?',
                        'correct' => 'Padding',
                        'distractors' => ['Margin', 'Outline'],
                        'explanation' => 'Padding sits between the content and the border; margin creates outer space outside the border.',
                    ],
                ),
            ],
            [
                'slug' => 'flexbox-and-css-grid',
                'title' => 'Flexbox & CSS Grid Layouts',
                'lesson_title' => 'Responsive Layouts with Flexbox and CSS Grid',
                'description' => 'Decide cleanly between 1D Flexbox alignment and 2D CSS Grid tracks.',
                'subject' => 'Web Development',
                'category' => 'web-frontend',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'One dimension vs. two dimensions',
                    'Flexbox excels at distributing space along a single row or column (navbars, button groups, centred cards). CSS Grid excels when both rows and columns need to align together (dashboards, card grids, page shells).',
                    '/images/lessons/web-dev/flexbox-grid.svg',
                    'Side-by-side comparison of 1D Flexbox axes and 2D CSS Grid tracks',
                    'Combine both: use Grid for the outer page or card matrix and Flexbox inside each card header.',
                    [
                        [
                            'heading' => 'Responsive grids without media-query bloat',
                            'body' => 'Using <code>grid-template-columns: repeat(auto-fit, minmax(260px, 1fr))</code> automatically adapts column counts across phone, tablet, and desktop widths.',
                        ],
                        [
                            'heading' => 'Preventing overflow in flex/grid children',
                            'body' => 'Flex and grid items default to <code>min-width: auto</code>; adding <code>min-w-0</code> lets long text truncate cleanly instead of pushing containers off-screen.',
                        ],
                    ],
                    'Reach for Flexbox when items flow along one axis; reach for Grid when items align in both rows and columns.',
                    [
                        'Flexbox is 1D (content-driven); Grid is 2D (track-driven).',
                        'gap spaces flex and grid children cleanly without negative margins.',
                        'min-width: 0 prevents long child content from breaking flex/grid layouts.',
                    ],
                ),
                'objectives' => [
                    'Choose between Flexbox and CSS Grid for a given UI layout.',
                    'Align items along main and cross axes in Flexbox.',
                    'Build responsive multi-column grids using fr units and minmax().',
                ],
                'key_takeaways' => [
                    'Flexbox aligns a single axis; Grid controls rows and columns simultaneously.',
                    'auto-fit + minmax() creates fluid responsive grids.',
                    'Always set min-w-0 on flex/grid children that contain truncating text.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['What is the primary structural difference between Flexbox and CSS Grid?', 'Flexbox is one-dimensional (one row or one column at a time), while CSS Grid is two-dimensional (rows and columns together).'],
                        ['Why is min-width: 0 often needed on a flex child?', 'Flex items default to min-width: auto, which can prevent long text or code blocks from shrinking and cause horizontal overflow.'],
                        ['What does the 1fr unit mean in CSS Grid?', 'One fraction of the remaining available space in the grid container.'],
                    ],
                    [
                        'front' => 'Which CSS property aligns Flexbox items along the MAIN axis?',
                        'correct' => 'justify-content',
                        'distractors' => ['align-items', 'place-self'],
                        'explanation' => 'justify-content distributes items along the main axis, whereas align-items aligns them along the cross axis.',
                    ],
                ),
            ],
            [
                'slug' => 'javascript-event-loop-and-async',
                'title' => 'JavaScript Event Loop & Async',
                'lesson_title' => 'JavaScript Concurrency: Event Loop, Promises, and Async/Await',
                'description' => 'Understand the call stack, microtask queue, macrotasks, and non-blocking async code.',
                'subject' => 'Web Development',
                'category' => 'web-frontend',
                'estimated_minutes' => 35,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Single-threaded but non-blocking',
                    'JavaScript runs on a single main thread with one call stack. Network fetches and timers are handed off to browser/runtime Web APIs so the UI stays responsive while work completes in the background.',
                    '/images/lessons/web-dev/js-event-loop.svg',
                    'JavaScript Event Loop diagram showing Call Stack, Web APIs, Microtask Queue, and Macrotask Queue',
                    'Microtasks (Promises and await continuations) always drain completely before the next macrotask or paint.',
                    [
                        [
                            'heading' => 'Microtasks vs. macrotasks',
                            'body' => 'A resolved <code>Promise.then()</code> callback runs in the microtask queue before a <code>setTimeout(fn, 0)</code> macrotask, even when the timeout delay is zero.',
                        ],
                        [
                            'heading' => 'Parallel vs. sequential await',
                            'body' => 'Awaiting independent requests one by one creates a waterfall. Use <code>Promise.all([fetchA(), fetchB()])</code> when tasks do not depend on each other.',
                        ],
                    ],
                    'Never block the main thread with heavy synchronous loops — the browser cannot paint or respond to clicks until the call stack clears.',
                    [
                        'JS runs one synchronous frame at a time on the call stack.',
                        'All microtasks (Promises) run before the next macrotask (setTimeout).',
                        'Use Promise.all() to run independent async operations concurrently.',
                    ],
                ),
                'objectives' => [
                    'Trace execution order across the call stack, microtask queue, and macrotask queue.',
                    'Write readable asynchronous code with async/await and try/catch.',
                    'Avoid unnecessary async waterfalls using Promise.all().',
                ],
                'key_takeaways' => [
                    'Microtasks always run ahead of macrotasks once the call stack empties.',
                    'async/await is syntactic sugar over Promises.',
                    'Promise.all() runs independent requests in parallel.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Which runs first after synchronous code finishes: a resolved Promise.then() or setTimeout(fn, 0)?', 'Promise.then(), because the microtask queue is drained completely before the next macrotask runs.'],
                        ['How do you run three independent async fetches in parallel?', 'Pass them to Promise.all([fetch1(), fetch2(), fetch3()]).'],
                        ['What happens to browser rendering if synchronous JS runs for 500ms?', 'The UI freezes and cannot paint or process clicks until the call stack becomes empty.'],
                    ],
                    [
                        'front' => 'Which queue holds resolved Promise callbacks and await continuations?',
                        'correct' => 'Microtask queue',
                        'distractors' => ['Macrotask queue', 'Call stack'],
                        'explanation' => 'Promise callbacks are queued as microtasks and drained immediately after the current call stack clears.',
                    ],
                ),
            ],
            [
                'slug' => 'dom-and-event-delegation',
                'title' => 'DOM & Event Delegation',
                'lesson_title' => 'DOM Manipulation and Event Delegation',
                'description' => 'Trace capture, target, and bubble phases and handle dynamic lists with a single listener.',
                'subject' => 'Web Development',
                'category' => 'web-frontend',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'How events travel through the DOM',
                    'When a user clicks a button inside a list, the event travels down from <code>window</code> to the target (capture phase), fires on the button (target phase), and bubbles back up through every ancestor (bubble phase).',
                    '/images/lessons/web-dev/dom-events.svg',
                    'DOM event propagation layers: Capture Phase, Target Phase, Bubble Phase, and Event Delegation',
                    'Bubbling enables event delegation: attach one listener on a container instead of hundreds on individual rows.',
                    [
                        [
                            'heading' => 'Event delegation in practice',
                            'body' => 'Listen on a parent <code>&lt;ul&gt;</code> and inspect <code>event.target.closest("button")</code>. Newly added items work automatically without re-binding listeners.',
                        ],
                        [
                            'heading' => 'preventDefault() vs. stopPropagation()',
                            'body' => '<code>preventDefault()</code> cancels the browser’s native action (like submitting a form), while <code>stopPropagation()</code> stops the event from bubbling to parent listeners.',
                        ],
                    ],
                    'Always clean up window/document event listeners when a component unmounts to prevent memory leaks.',
                    [
                        'Events flow Capture → Target → Bubble.',
                        'Event delegation uses bubbling to handle many child elements with one listener.',
                        'preventDefault() cancels native browser behaviour; stopPropagation() halts bubbling.',
                    ],
                ),
                'objectives' => [
                    'Trace capture, target, and bubble phases of a DOM event.',
                    'Implement event delegation using event.target.closest().',
                    'Distinguish preventDefault() from stopPropagation().',
                ],
                'key_takeaways' => [
                    'Event delegation reduces memory usage and handles dynamically added elements.',
                    'event.target is the deepest clicked node; event.currentTarget is the listener’s element.',
                    'Remove global listeners on component teardown.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['What is the difference between event.target and event.currentTarget?', 'event.target is the exact element that triggered the event; event.currentTarget is the element the listener is attached to.'],
                        ['Why is event delegation useful for large or dynamic lists?', 'One listener on the parent container handles all current and future child items with minimal memory overhead.'],
                        ['What does event.preventDefault() do?', 'It cancels the browser’s default action (such as form submission or following a link) without stopping propagation.'],
                    ],
                    [
                        'front' => 'In what order do the three DOM event propagation phases occur?',
                        'correct' => 'Capture → Target → Bubble',
                        'distractors' => ['Bubble → Target → Capture', 'Target → Capture → Bubble'],
                        'explanation' => 'DOM events travel down from window during capture, reach the target, and then bubble back up.',
                    ],
                ),
            ],
            [
                'slug' => 'browser-storage-and-caching',
                'title' => 'Browser Storage & HTTP Caching',
                'lesson_title' => 'Browser Storage, Cookies, and HTTP Cache Control',
                'description' => 'Choose between cookies, localStorage, sessionStorage, IndexedDB, and HTTP cache headers.',
                'subject' => 'Web Development',
                'category' => 'web-apis',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Putting data in the right browser bucket',
                    'Browsers provide several storage mechanisms with different lifetimes, capacities, and security boundaries. Picking the wrong one can leak secrets to XSS or bloat every HTTP request.',
                    '/images/lessons/web-dev/browser-storage-caching.svg',
                    'Grid comparing Cookies, localStorage, sessionStorage, and HTTP Cache / IndexedDB',
                    'Keep authentication tokens in HttpOnly cookies, UI preferences in localStorage, and static assets in HTTP cache.',
                    [
                        [
                            'heading' => 'Why HttpOnly cookies protect sessions',
                            'body' => 'JavaScript can read <code>localStorage</code> and <code>sessionStorage</code>, so an XSS bug can steal anything stored there. An <code>HttpOnly</code> cookie cannot be read by JavaScript at all.',
                        ],
                        [
                            'heading' => 'HTTP caching with Cache-Control and ETag',
                            'body' => 'Fingerprinted assets (like Vite bundles) can be cached for a year with <code>Cache-Control: public, max-age=31536000, immutable</code>, while dynamic JSON can use <code>ETag</code> for fast <code>304 Not Modified</code> checks.',
                        ],
                    ],
                    'Never store sensitive auth tokens or passwords in localStorage; keep session credentials in HttpOnly, Secure cookies.',
                    [
                        'Cookies travel with HTTP requests; localStorage and sessionStorage stay client-only.',
                        'sessionStorage clears when the tab closes; localStorage persists.',
                        'Cache-Control and ETag avoid re-downloading unchanged files.',
                    ],
                ),
                'objectives' => [
                    'Compare cookies, localStorage, sessionStorage, and IndexedDB.',
                    'Explain why HttpOnly cookies are safer than localStorage for auth tokens.',
                    'Use Cache-Control and ETag headers to speed up repeat visits.',
                ],
                'key_takeaways' => [
                    'localStorage persists across restarts; sessionStorage is scoped to one tab.',
                    'HttpOnly prevents client-side JS from reading session cookies.',
                    'Content-hashed build assets can be cached immutably.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Why should authentication tokens avoid localStorage?', 'Any script running on the page (including an XSS payload) can read localStorage, whereas HttpOnly cookies are hidden from JavaScript.'],
                        ['When is sessionStorage cleared?', 'Automatically when the browser tab or window is closed.'],
                        ['What does an HTTP 304 Not Modified response mean?', 'The browser’s cached copy is still fresh (matched ETag/Last-Modified), so the server skips sending the response body.'],
                    ],
                    [
                        'front' => 'Which browser storage mechanism is automatically sent with matching HTTP requests?',
                        'correct' => 'Cookies',
                        'distractors' => ['localStorage', 'IndexedDB'],
                        'explanation' => 'Browsers automatically attach matching cookies in the Cookie request header; Web Storage and IndexedDB are client-only.',
                    ],
                ),
            ],
            [
                'slug' => 'web-authentication-sessions-jwt',
                'title' => 'Web Auth: Sessions & JWT',
                'lesson_title' => 'Authentication: Cookie Sessions vs. JSON Web Tokens',
                'description' => 'Compare stateful server sessions with stateless signed JWTs and pick the right fit.',
                'subject' => 'Web Development',
                'category' => 'web-apis',
                'estimated_minutes' => 35,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Authentication vs. authorisation',
                    '<strong>Authentication</strong> proves who the user is (login, passkey, OAuth). <strong>Authorisation</strong> checks what that user is allowed to do (policies, roles, workspace membership).',
                    '/images/lessons/web-dev/web-auth-sessions-jwt.svg',
                    'Comparison of stateful cookie sessions and stateless JSON Web Tokens (JWT)',
                    'For browser web apps, cookie sessions give instant revocation; for cross-service APIs, short-lived JWTs avoid central lookups.',
                    [
                        [
                            'heading' => 'A JWT is signed, not encrypted',
                            'body' => 'Anyone can Base64-decode a JWT payload and read its claims. The signature only proves the token was issued by your server and has not been tampered with.',
                        ],
                        [
                            'heading' => 'Revocation and rotation',
                            'body' => 'Deleting a session row logs a user out immediately. With stateless JWTs, tokens remain valid until expiry unless you pair short-lived access tokens with revocable refresh tokens.',
                        ],
                    ],
                    'Never place secrets or sensitive personal data inside a JWT payload — Base64 is encoding, not encryption.',
                    [
                        'Authentication verifies identity; authorisation checks permissions.',
                        'Server sessions allow instant revocation and small cookies.',
                        'JWT payloads are readable by anyone; the signature only guarantees integrity.',
                    ],
                ),
                'objectives' => [
                    'Distinguish authentication from authorisation.',
                    'Compare stateful cookie sessions with stateless JWTs.',
                    'Explain why JWT payloads must never hold secrets and how refresh tokens work.',
                ],
                'key_takeaways' => [
                    'Cookie sessions are the simplest, safest default for first-party web apps.',
                    'JWT signatures prevent tampering, not reading.',
                    'Keep JWT lifetimes short and rotate refresh tokens.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Can a user decode and read the payload of a standard JWT?', 'Yes — the payload is only Base64Url-encoded, not encrypted. The signature only prevents tampering.'],
                        ['Why is revoking a user’s access easier with server sessions than stateless JWTs?', 'Deleting the session record on the server invalidates it immediately, whereas a stateless JWT stays valid until it expires.'],
                        ['What is the difference between authentication and authorisation?', 'Authentication confirms who you are; authorisation determines what actions or resources you may access.'],
                    ],
                    [
                        'front' => 'Which part of a JWT (header.payload.signature) prevents an attacker from altering claims?',
                        'correct' => 'The signature',
                        'distractors' => ['Base64 encoding', 'The header'],
                        'explanation' => 'Verifying the HMAC or asymmetric signature detects any modification to the header or payload.',
                    ],
                ),
            ],
            [
                'slug' => 'rest-api-design-and-validation',
                'title' => 'REST API Design & Validation',
                'lesson_title' => 'Designing Predictable REST APIs',
                'description' => 'Structure resource URLs, validate inputs strictly, paginate lists, and version safely.',
                'subject' => 'Web Development',
                'category' => 'web-apis',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Resources, not RPC verb URLs',
                    'Well-designed REST APIs model plural nouns (<code>/api/v1/courses</code>, <code>/api/v1/courses/7/lessons</code>) and let HTTP methods express the action instead of inventing URLs like <code>/getCourseById</code>.',
                    '/images/lessons/web-dev/rest-api-design.svg',
                    'REST API request pipeline: Resource URL, Validation (422), Authorization (401/403), and Paginated Serialization',
                    'Validate and authorise every request before touching the database, and always paginate unbounded collections.',
                    [
                        [
                            'heading' => 'Pagination and consistent shapes',
                            'body' => 'Never return an unbounded <code>SELECT *</code> from an API endpoint. Use cursor or offset pagination and return a consistent envelope for data and field-level validation errors.',
                        ],
                        [
                            'heading' => 'Explicit API resources',
                            'body' => 'Transform models through dedicated API Resource classes so internal columns (like password hashes or internal flags) are never leaked accidentally.',
                        ],
                    ],
                    'Treat every API payload as untrusted input: validate types, lengths, and workspace ownership on the server every time.',
                    [
                        'Use plural resource nouns in URLs and HTTP verbs for actions.',
                        'Validate inputs early and return structured 422 errors.',
                        'Paginate collections and serialise through explicit API resources.',
                    ],
                ),
                'objectives' => [
                    'Design clean, noun-based REST endpoints and HTTP status responses.',
                    'Apply server-side validation, authorisation, and pagination.',
                    'Prevent data leaks using explicit API Resource transformers.',
                ],
                'key_takeaways' => [
                    'Consistent URLs and error shapes make APIs predictable for every client.',
                    'Always paginate list endpoints to protect database and memory.',
                    'Explicit serializers prevent accidental column exposure.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Why should APIs serialize models through explicit Resource classes instead of returning raw database rows?', 'Explicit resources control the contract, prevent accidental leaks of internal columns, and keep responses stable when schemas evolve.'],
                        ['Why must collection endpoints be paginated?', 'Unbounded queries can exhaust server memory, slow down the database, and send huge payloads to clients.'],
                        ['Which URL follows REST conventions better: POST /createDeck or POST /api/v1/decks?', 'POST /api/v1/decks — REST uses plural nouns for resources and HTTP methods for actions.'],
                    ],
                    [
                        'front' => 'Which HTTP status code is standard when a JSON API request fails field validation?',
                        'correct' => '422 Unprocessable Entity',
                        'distractors' => ['200 OK', '500 Internal Server Error'],
                        'explanation' => '422 tells the client the request syntax was valid JSON, but field values failed validation rules.',
                    ],
                ),
            ],
            [
                'slug' => 'frontend-state-and-routing',
                'title' => 'Frontend State & SPA Routing',
                'lesson_title' => 'Managing URL, Server, and Local UI State',
                'description' => 'Keep state in the right layer so views stay in sync and shareable links work.',
                'subject' => 'Web Development',
                'category' => 'web-frontend',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Not all state belongs in a global store',
                    'Most frontend bugs come from duplicating state in two places and letting them drift out of sync. Separating URL state, server state, local component state, and derived values keeps apps dramatically simpler.',
                    '/images/lessons/web-dev/frontend-state-routing.svg',
                    'Four frontend state categories: URL/Route State, Server State, Local Component State, and Derived State',
                    'Compute derived values on the fly instead of mirroring them in separate refs or watchers.',
                    [
                        [
                            'heading' => 'Put filters and active tabs in the URL',
                            'body' => 'When search queries, category filters, and pagination live in the URL query string, refreshing the page or sharing a link restores the exact view.',
                        ],
                        [
                            'heading' => 'Derive, do not duplicate',
                            'body' => 'If you already have a list of lessons with completion flags, compute <code>completedCount</code> with <code>computed()</code> instead of maintaining a separate counter that can go stale.',
                        ],
                    ],
                    'Before adding a new piece of state, ask: can this live in the URL, come from server props, or be computed from existing data?',
                    [
                        'Keep shareable filters and pagination in the URL.',
                        'Treat backend responses / Inertia props as the source of truth for server data.',
                        'Prefer computed/derived values over manually synchronised copies.',
                    ],
                ),
                'objectives' => [
                    'Categorise frontend state into URL, server, local, and derived state.',
                    'Eliminate state-sync bugs by computing derived values.',
                    'Use URL query parameters for shareable filters and navigation.',
                ],
                'key_takeaways' => [
                    'URL state survives refreshes and supports the browser back button.',
                    'Never duplicate server data into separate local state unless editing a form draft.',
                    'Computed properties stay automatically in sync.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['Why should search queries and active filters live in the URL query string?', 'So users can refresh, bookmark, share links, and use the browser back button without losing their view.'],
                        ['Why is computed/derived state preferred over copying values into a second variable?', 'Derived state automatically updates when its source changes and cannot drift out of sync.'],
                        ['Where should modal open/close state usually live?', 'As local component state inside the component that owns the modal.'],
                    ],
                    [
                        'front' => 'Which state category is best for a list’s filtered item count when you already have the list?',
                        'correct' => 'Derived (computed) state',
                        'distractors' => ['Global cookie state', 'Duplicated local ref updated in watchers'],
                        'explanation' => 'Computing the count directly from the source list guarantees it can never become stale.',
                    ],
                ),
            ],
            [
                'slug' => 'web-performance-and-core-web-vitals',
                'title' => 'Web Performance & Core Web Vitals',
                'lesson_title' => 'Web Performance: LCP, INP, and CLS',
                'description' => 'Optimise real-world loading, interactivity, and layout stability with Core Web Vitals.',
                'subject' => 'Web Development',
                'category' => 'web-frontend',
                'estimated_minutes' => 30,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'Measure what users actually feel',
                    'Fast pages convert better and feel effortless. Core Web Vitals measure three concrete user experiences: how fast the main content appears (<strong>LCP</strong>), how quickly clicks respond (<strong>INP</strong>), and whether elements jump around while loading (<strong>CLS</strong>).',
                    '/images/lessons/web-dev/web-performance-cwv.svg',
                    'Grid of Core Web Vitals targets: LCP <= 2.5s, INP <= 200ms, CLS <= 0.1, and asset hygiene',
                    'Reserve space for images, lazy-load below-the-fold media, and keep main-thread JS bundles lean.',
                    [
                        [
                            'heading' => 'High-leverage wins',
                            'body' => 'Most performance problems come from shipping too much JavaScript or unoptimised media.',
                            'bullets' => [
                                '<strong>LCP:</strong> preload the hero image and avoid render-blocking scripts.',
                                '<strong>INP:</strong> break up heavy JS work and avoid layout thrashing.',
                                '<strong>CLS:</strong> always give images explicit dimensions or aspect ratios.',
                            ],
                        ],
                    ],
                    'Profile before optimising: fixing one 2 MB uncompressed hero image beats micro-optimising a loop.',
                    [
                        'LCP tracks loading speed (target ≤ 2.5s).',
                        'INP tracks interaction responsiveness (target ≤ 200ms).',
                        'CLS tracks unexpected layout shifts (target ≤ 0.1).',
                    ],
                ),
                'objectives' => [
                    'Define LCP, INP, and CLS and their good thresholds.',
                    'Eliminate layout shifts by reserving media dimensions.',
                    'Reduce initial load cost with code splitting and lazy loading.',
                ],
                'key_takeaways' => [
                    'LCP measures perceived load; INP measures responsiveness; CLS measures visual stability.',
                    'Use loading="lazy" below the fold, never on the above-the-fold LCP hero image.',
                    'Explicit image dimensions prevent jarring layout jumps.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['What does CLS (Cumulative Layout Shift) measure?', 'How much visible content unexpectedly jumps or shifts position while a page loads.'],
                        ['How do you prevent an image from causing layout shift when it loads?', 'Specify its width/height attributes or CSS aspect-ratio so the browser reserves space before the image downloads.'],
                        ['Should you put loading="lazy" on the main above-the-fold hero image?', 'No — lazy-loading the hero image delays LCP; keep it eager or give it fetchpriority="high".'],
                    ],
                    [
                        'front' => 'Which Core Web Vital measures how quickly a page responds to user clicks and taps?',
                        'correct' => 'INP (Interaction to Next Paint)',
                        'distractors' => ['CLS (Cumulative Layout Shift)', 'LCP (Largest Contentful Paint)'],
                        'explanation' => 'INP measures interaction latency (target ≤ 200ms), LCP measures main-content load, and CLS measures visual stability.',
                    ],
                ),
            ],
            [
                'slug' => 'web-security-cors-csp-headers',
                'title' => 'CORS, CSP & Browser Security',
                'lesson_title' => 'Browser Security: Same-Origin Policy, CORS, and CSP',
                'description' => 'Configure CORS safely, harden pages with Content-Security-Policy, and enforce HTTPS.',
                'subject' => 'Web Development',
                'category' => 'web-apis',
                'estimated_minutes' => 35,
                'lesson_minutes' => 15,
                'content' => $this->buildLessonHtml(
                    'How the browser isolates origins',
                    'An <strong>origin</strong> is the exact combination of scheme, host, and port (for example <code>https://example.com:443</code>). The Same-Origin Policy stops a random website from reading responses from your authenticated banking or school portal.',
                    '/images/lessons/web-dev/web-security-headers.svg',
                    'Layered browser security controls: Same-Origin Policy & CORS, Content-Security-Policy, HSTS, and SameSite cookies',
                    'CORS relaxes the Same-Origin Policy only for trusted origins; CSP restricts where scripts and assets may load from.',
                    [
                        [
                            'heading' => 'CORS is a browser safeguard, not a firewall',
                            'body' => 'CORS headers tell browsers which frontend origins may read responses. Never set <code>Access-Control-Allow-Origin: *</code> together with credentials, and remember curl/servers ignore CORS — always enforce authentication on the backend.',
                        ],
                        [
                            'heading' => 'Content-Security-Policy (CSP)',
                            'body' => 'A strict CSP header blocks unauthorised inline scripts and third-party script hosts, giving strong defence-in-depth if an XSS bug ever slips through.',
                        ],
                    ],
                    'Never reflect an arbitrary request Origin header back into Access-Control-Allow-Origin — check it against an explicit allowlist.',
                    [
                        'An origin is scheme + host + port.',
                        'CORS controls which browser origins can read cross-origin responses.',
                        'CSP and HSTS provide defence-in-depth against XSS and protocol downgrades.',
                    ],
                ),
                'objectives' => [
                    'Define a web origin and explain the Same-Origin Policy.',
                    'Configure CORS safely without wildcard-plus-credentials mistakes.',
                    'Explain how CSP and HSTS protect users in production.',
                ],
                'key_takeaways' => [
                    'CORS protects browser users; backend auth still protects APIs from non-browser clients.',
                    'CSP limits script execution to trusted sources.',
                    'HSTS forces browsers to connect exclusively over HTTPS.',
                ],
                'cards' => $this->buildCards(
                    [
                        ['What three components make up a web origin?', 'Scheme (protocol), host (domain), and port.'],
                        ['Does CORS stop a curl script or backend server from calling your API?', 'No — CORS is enforced only by web browsers. Always enforce authentication and authorisation on the server.'],
                        ['What does HSTS (Strict-Transport-Security) do?', 'It instructs browsers to connect to your domain exclusively over HTTPS for a configured duration.'],
                    ],
                    [
                        'front' => 'Which HTTP security header restricts which script and asset sources a browser is allowed to load?',
                        'correct' => 'Content-Security-Policy (CSP)',
                        'distractors' => ['Cache-Control', 'Accept-Language'],
                        'explanation' => 'CSP whitelists trusted sources for scripts, styles, images, and frames to mitigate XSS attacks.',
                    ],
                ),
            ],
        ];
    }
}
