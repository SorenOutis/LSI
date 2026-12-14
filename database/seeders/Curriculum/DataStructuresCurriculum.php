<?php

namespace Database\Seeders\Curriculum;

class DataStructuresCurriculum extends CourseCurriculum
{
    public function course(): array
    {
        return [
            'name' => 'Data Structures & Algorithms',
            'description' => 'Build problem-solving fluency: complexity analysis, arrays, lists, stacks, queues, hash tables, trees, graphs, sorting, searching, and dynamic programming.',
            'module_title' => 'Algorithms & Data Structures',
            'module_description' => 'Twelve lessons covering asymptotic analysis, linear structures, trees, graphs, sorting, searching, and dynamic programming.',
            'learner_badge_name' => 'Data Structures & Algorithms Specialist',
            'learner_badge_description' => 'Completed all 12 lessons in Data Structures & Algorithms.',
        ];
    }

    public function categories(): array
    {
        return [
            [
                'name' => 'Complexity & Analysis',
                'slug' => 'algorithm-analysis',
                'description' => 'Asymptotic growth, cases, and amortized cost.',
                'sort_order' => 1,
            ],
            [
                'name' => 'Linear Structures',
                'slug' => 'linear-structures',
                'description' => 'Arrays, strings, linked lists, stacks, queues, and hash tables.',
                'sort_order' => 2,
            ],
            [
                'name' => 'Trees & Graphs',
                'slug' => 'trees-graphs',
                'description' => 'Traversal, balanced trees, heaps, and graph algorithms.',
                'sort_order' => 3,
            ],
            [
                'name' => 'Algorithm Design',
                'slug' => 'algorithm-design',
                'description' => 'Recursion, sorting, searching, windows, and dynamic programming.',
                'sort_order' => 4,
            ],
        ];
    }

    public function topics(): array
    {
        return [
            $this->topic(
                slug: 'complexity-and-big-o',
                title: 'Complexity & Big-O',
                lessonTitle: 'Complexity, Big-O, and Algorithm Analysis',
                description: 'Reason about growth rates before optimizing code.',
                subject: 'Algorithms',
                category: 'algorithm-analysis',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Measure growth, not stopwatch seconds',
                introParagraph: 'Big-O describes how an algorithm\'s resource use grows as input grows. It ignores constant factors and machine speed, which is exactly what makes it useful for comparing designs.',
                imageSrc: '/images/lessons/data-structures/complexity-big-o.svg',
                imageAlt: 'Diagram comparing constant, logarithmic, linear, and quadratic growth curves',
                imageCaption: 'Growth rate determines which algorithm survives larger inputs.',
                sections: [
                    [
                        'heading' => 'Counting operations',
                        'body' => 'Identify the input size and count how many times the dominant operation runs. A single loop over n items is O(n); nested loops over the same input are O(n²). Drop constants and lower-order terms because they do not change the asymptotic class. Separate time complexity from space complexity.',
                    ],
                    [
                        'heading' => 'Best, average, and worst case',
                        'body' => 'An algorithm can have different costs for different inputs. Binary search is O(log n) worst case; quicksort is O(n log n) average but O(n²) worst case. State which case you mean, and prefer guarantees when adversarial input is possible.',
                    ],
                    [
                        'heading' => 'Amortized cost and recurrences',
                        'body' => 'A dynamic array append is O(n) when it resizes but O(1) amortized across many appends. Recurrences describe divide-and-conquer work; the master theorem resolves common forms. Amortized analysis is not the same as average case: it bounds a sequence of operations.',
                    ],
                ],
                callout: 'Big-O describes growth, not speed.',
                objectives: ['Derive time and space complexity from code', 'Distinguish best, average, and worst cases', 'Explain amortized cost and simple recurrences'],
                takeaways: ['Constants matter in practice but not in asymptotic class.', 'Worst-case guarantees matter for adversarial inputs.', 'Amortized bounds apply to operation sequences.'],
                basicPairs: [
                    ['What does O(log n) typically imply?', 'The input is repeatedly halved, as in binary search or balanced-tree operations.'],
                    ['Why is dynamic array append amortized O(1)?', 'Occasional resizes copy elements, but the total cost across many appends is linear.'],
                    ['What is the difference between average and amortized complexity?', 'Average is over input distributions; amortized is a guaranteed bound over a sequence of operations.'],
                    ['When does an O(n²) algorithm remain acceptable?', 'When inputs are small or bounded, or when clarity and constant factors matter more than scale.'],
                ],
                mcq: [
                    'front' => 'What does Big-O primarily describe?',
                    'correct' => 'Asymptotic growth of resource use',
                    'distractors' => ['Exact runtime in milliseconds', 'Lines of code'],
                    'explanation' => 'Big-O classifies growth as input size increases, ignoring constants.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Size the input before you optimize', '10,000 items with a nested loop → 100,000,000 steps', 'One pass over the same input → 10,000 steps'],
                    steps: [
                        'Name the input size and the case you care about.',
                        'Count how often the dominant operation runs.',
                        'Drop constants and lower-order terms.',
                        'Write the growth class next to the function.',
                    ],
                    pair: [
                        'avoid' => 'Two algorithms compared by one stopwatch run on a small list.',
                        'prefer' => 'Two algorithms compared by growth class on the largest realistic input.',
                    ],
                    tip: 'When two loops run over the same input, suspect quadratic time first.',
                    glossary: [
                        'Big-O' => 'The growth class of an algorithm as the input size increases.',
                        'Amortized cost' => 'The cost per operation averaged over a long sequence.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'arrays-and-strings',
                title: 'Arrays & Strings',
                lessonTitle: 'Arrays, Dynamic Arrays, and String Techniques',
                description: 'Exploit contiguous memory with indexing and window techniques.',
                subject: 'Algorithms',
                category: 'linear-structures',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Indexing is the superpower',
                introParagraph: 'Arrays store elements contiguously, so index access is constant time. Insertion and deletion in the middle require shifting, which is why dynamic arrays trade occasional copying for fast appends.',
                imageSrc: '/images/lessons/data-structures/arrays-strings.svg',
                imageAlt: 'Diagram of contiguous array indexing, dynamic resizing, and a sliding window',
                imageCaption: 'Contiguous storage enables O(1) indexing and cache-friendly iteration.',
                sections: [
                    [
                        'heading' => 'Indexing and dynamic arrays',
                        'body' => 'An array maps an index to an offset from the base address, giving O(1) access. Fixed arrays cannot grow; dynamic arrays allocate extra capacity and copy on resize. Appends are amortized O(1), while middle insertion and deletion are O(n) because later elements shift.',
                    ],
                    [
                        'heading' => 'Two pointers and sliding windows',
                        'body' => 'Two pointers can scan a sorted array from both ends or maintain a window over a contiguous range. A sliding window expands and shrinks while preserving an invariant, turning many O(n²) scans into O(n). Prefix sums answer repeated range-sum queries in O(1) after O(n) preprocessing.',
                    ],
                    [
                        'heading' => 'Strings and immutability',
                        'body' => 'Strings are sequences of characters, often immutable. Repeated concatenation can copy the whole string, so build with a list or builder when accumulating output. Unicode complicates indexing because user-perceived characters may span multiple code points. Clarify byte, code unit, and character semantics.',
                    ],
                ],
                callout: 'Contiguous memory makes indexing cheap and insertion expensive.',
                objectives: ['Analyze array and dynamic-array operations', 'Apply two-pointer, window, and prefix-sum techniques', 'Handle string indexing and immutability correctly'],
                takeaways: ['Random access is O(1); middle insertion is O(n).', 'A maintained window invariant turns nested scans into linear passes.', 'Prefix sums trade memory for constant-time range queries.'],
                basicPairs: [
                    ['What is the cost of inserting at the front of an array?', 'O(n), because every existing element must shift.'],
                    ['When is a sliding window applicable?', 'When a contiguous subarray or substring must satisfy a condition that can be maintained incrementally.'],
                    ['Why can repeated string concatenation be slow?', 'Immutable strings may be copied on each concatenation, causing quadratic total work.'],
                    ['What does a prefix-sum array enable?', 'O(1) range-sum queries after O(n) preprocessing.'],
                ],
                mcq: [
                    'front' => 'What is the time complexity of indexing an array by position?',
                    'correct' => 'O(1)',
                    'distractors' => ['O(log n)', 'O(n)'],
                    'explanation' => 'The address is computed directly from the base and offset.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the work before you slice', '100,000 items with a front insert → 100,000 shifts', 'One index read stays constant whatever the length'],
                    steps: [
                        'Check whether the data is sorted or contiguous.',
                        'Try a two-pointer scan from both ends.',
                        'Keep one window condition true while the edges move.',
                        'Measure on the largest input you expect.',
                    ],
                    pair: [
                        'avoid' => 'Building a string with += inside a loop.',
                        'prefer' => 'Collecting the parts in a list and joining them once.',
                    ],
                    tip: 'Prefix sums turn repeated range questions into one subtraction.',
                    glossary: [
                        'Sliding window' => 'A contiguous range that grows and shrinks while one condition stays true.',
                        'Prefix sum' => 'A running total array that answers range sums in constant time.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'linked-lists',
                title: 'Linked Lists',
                lessonTitle: 'Linked Lists: Pointers, Reversal, and Cycle Detection',
                description: 'Use node-based structures where splicing matters more than indexing.',
                subject: 'Algorithms',
                category: 'linear-structures',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Pointers replace offsets',
                introParagraph: 'A linked list stores each element in a node with a reference to the next node. Access requires traversal, but insertion and deletion at a known node are constant time.',
                imageSrc: '/images/lessons/data-structures/linked-lists.svg',
                imageAlt: 'Diagram of singly and doubly linked lists with pointer updates and cycle detection',
                imageCaption: 'Pointer updates splice nodes without shifting the rest of the structure.',
                sections: [
                    [
                        'heading' => 'Nodes and variants',
                        'body' => 'A singly linked list stores a value and a next pointer; a doubly linked list also stores previous. A sentinel or dummy head simplifies edge cases at the front. Access and search are O(n), insertion or deletion at a known node is O(1), and finding that node may still be O(n).',
                    ],
                    [
                        'heading' => 'Reversal and merging',
                        'body' => 'Iterative reversal tracks previous, current, and next pointers, redirecting each next link. Recursive reversal uses the call stack and can overflow on long lists. Merging two sorted lists advances the smaller head, which is the core of merge sort\'s combine step.',
                    ],
                    [
                        'heading' => 'Cycle detection and middle nodes',
                        'body' => 'Floyd\'s tortoise-and-hare uses slow and fast pointers; if they meet, a cycle exists. To find the cycle start, reset one pointer to the head and advance both one step at a time. The same pattern finds the middle node in one pass without knowing the length.',
                    ],
                ],
                callout: 'A linked list trades random access for cheap splicing.',
                objectives: ['Implement linked-list operations with correct pointer updates', 'Reverse and merge lists iteratively', 'Detect cycles and find middle nodes with two pointers'],
                takeaways: ['Dummy heads eliminate many null-edge cases.', 'Save the next pointer before redirecting a link.', 'Fast and slow pointers solve cycle and midpoint problems.'],
                basicPairs: [
                    ['Why use a dummy head node?', 'It gives every real node a predecessor, simplifying insertion and deletion at the front.'],
                    ['What is the space complexity of recursive list reversal?', 'O(n) due to the call stack.'],
                    ['How does Floyd\'s algorithm detect a cycle?', 'A fast pointer moving two steps meets a slow pointer moving one step if a cycle exists.'],
                    ['What is the cost of deleting a known node in a singly linked list?', 'O(1) to relink, assuming you already have a reference to its predecessor.'],
                ],
                mcq: [
                    'front' => 'How does Floyd\'s cycle-detection algorithm work?',
                    'correct' => 'Slow and fast pointers meet inside a cycle',
                    'distractors' => ['It sorts the list first', 'It stores every node in an array'],
                    'explanation' => 'The fast pointer gains on the slow pointer until they meet if a cycle exists.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the nodes you must walk', '10,000 nodes searched by value → up to 10,000 steps', 'A full reversal still visits every node once'],
                    steps: [
                        'Draw the list and its pointers before you code.',
                        'Add a dummy head to remove the front edge case.',
                        'Save the next node before you redirect a link.',
                        'Test the empty, one-node, and two-node lists.',
                    ],
                    pair: [
                        'avoid' => 'A pointer update that drops the rest of the list.',
                        'prefer' => 'Saving the next node before you redirect the link.',
                    ],
                    tip: 'Fast and slow pointers find the middle and a cycle in one pass.',
                    glossary: [
                        'Dummy head' => 'A sentinel node in front of the list that removes edge cases.',
                        'Cycle' => 'A node that is reached again by following next pointers.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'stacks-and-queues',
                title: 'Stacks & Queues',
                lessonTitle: 'Stacks, Queues, Deques, and Their Applications',
                description: 'Choose the right access discipline for the problem.',
                subject: 'Algorithms',
                category: 'linear-structures',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Restrict access to simplify reasoning',
                introParagraph: 'A stack exposes the most recent item; a queue exposes the oldest. These restrictions make certain algorithms and state machines dramatically simpler.',
                imageSrc: '/images/lessons/data-structures/stacks-queues.svg',
                imageAlt: 'Diagram of LIFO stack, FIFO queue, deque, and breadth-first traversal',
                imageCaption: 'LIFO and FIFO access disciplines drive parsing and traversal order.',
                sections: [
                    [
                        'heading' => 'Stacks and LIFO',
                        'body' => 'Push and pop operate at one end in O(1). Stacks support function calls, undo history, expression parsing, and depth-first traversal. A monotonic stack maintains elements in sorted order to find next-greater or previous-smaller elements in linear time.',
                    ],
                    [
                        'heading' => 'Queues and FIFO',
                        'body' => 'Enqueue at the back and dequeue from the front. A linked list or ring buffer gives O(1) operations; a Python list pop from the front is O(n). Queues drive breadth-first search, task scheduling, and producer-consumer pipelines.',
                    ],
                    [
                        'heading' => 'Deques and implementation',
                        'body' => 'A double-ended queue supports O(1) insertion and removal at both ends, making it suitable for sliding-window maxima and palindrome checks. Clarify whether the problem needs one end, both ends, or priority ordering, because those are different abstractions.',
                    ],
                ],
                callout: 'Choose the structure by which end must be accessed.',
                objectives: ['Implement stack and queue operations efficiently', 'Apply LIFO and FIFO to parsing and traversal', 'Recognize deque and monotonic-stack patterns'],
                takeaways: ['A Python list is a stack but not an efficient queue.', 'BFS uses a queue; DFS can use a stack or recursion.', 'Monotonic stacks solve next-greater queries in O(n).'],
                basicPairs: [
                    ['Why is list.pop(0) inefficient?', 'It shifts every remaining element, making it O(n).'],
                    ['Which traversal uses a queue?', 'Breadth-first search.'],
                    ['What does a monotonic stack help find?', 'The next greater or previous smaller element for each item in linear time.'],
                    ['When is a deque appropriate?', 'When items must be added or removed efficiently at both ends.'],
                ],
                mcq: [
                    'front' => 'Which data structure does breadth-first search use?',
                    'correct' => 'A queue',
                    'distractors' => ['A stack', 'A binary heap'],
                    'explanation' => 'BFS processes nodes in discovery order, so it uses FIFO.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Pick the end you need before you code', '1,000,000 pushes and pops → linear total time', 'Removing the front of a list shifts every item'],
                    steps: [
                        'Decide which end you add to and which you remove from.',
                        'Use a list for a stack and a deque for a queue.',
                        'Track the queue size to separate breadth-first levels.',
                        'Test the empty structure before the full one.',
                    ],
                    pair: [
                        'avoid' => 'A list with pop(0) used as a queue.',
                        'prefer' => 'A deque with popleft used as a queue.',
                    ],
                    tip: 'If the next item to process is the newest, use a stack.',
                    glossary: [
                        'LIFO' => 'Last in, first out: the newest item leaves first.',
                        'FIFO' => 'First in, first out: the oldest item leaves first.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'hash-tables',
                title: 'Hash Tables',
                lessonTitle: 'Hash Tables: Collisions, Load Factor, and Design',
                description: 'Trade memory for average constant-time lookup.',
                subject: 'Algorithms',
                category: 'linear-structures',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Hashing maps keys to buckets',
                introParagraph: 'A hash function converts a key into an index. Collisions are inevitable, so the implementation must resolve them and resize before the table becomes dense.',
                imageSrc: '/images/lessons/data-structures/hash-tables.svg',
                imageAlt: 'Diagram of hash buckets, collision chaining, load factor, and resizing',
                imageCaption: 'Good hash distribution and a bounded load factor keep operations near constant time.',
                sections: [
                    [
                        'heading' => 'Hash functions and collisions',
                        'body' => 'A good hash function distributes keys uniformly and is deterministic for equal keys. Separate chaining stores colliding entries in a bucket list; open addressing probes for another slot. Worst-case lookup is O(n) when every key collides, even though the average is O(1).',
                    ],
                    [
                        'heading' => 'Load factor and resizing',
                        'body' => 'Load factor is entries divided by buckets. As it rises, collisions and probe lengths increase. Resizing allocates a larger table and rehashes entries, which is O(n) for that operation but amortized O(1) across insertions. Choose initial capacity and growth policy for the workload.',
                    ],
                    [
                        'heading' => 'Sets, maps, and problem patterns',
                        'body' => 'Hash sets answer membership and deduplicate; hash maps count frequencies, group records, and cache computed results. Keys must be hashable and immutable in effect. Do not rely on iteration order unless the language guarantees it, and consider sorted structures when range queries are required.',
                    ],
                ],
                callout: 'Average O(1) depends on good hashing and bounded load.',
                objectives: ['Explain collision resolution and load factor', 'Analyze average and worst-case hash-table cost', 'Apply sets and maps to counting and lookup problems'],
                takeaways: ['Hash tables optimize membership and key lookup.', 'Worst-case performance degrades under adversarial collisions.', 'Range queries usually need a tree or sorted structure instead.'],
                basicPairs: [
                    ['What is a hash collision?', 'Two different keys mapping to the same bucket or slot.'],
                    ['What is load factor?', 'The number of stored entries divided by the number of buckets; keeping it bounded keeps average lookup and insertion close to constant time.'],
                    ['Why is resizing amortized O(1)?', 'Rehashing costs O(n), but it happens rarely enough that the total across insertions is linear.'],
                    ['When should a hash map not be used?', 'When ordered iteration or range queries are required.'],
                ],
                mcq: [
                    'front' => 'What is the average lookup complexity of a well-sized hash table?',
                    'correct' => 'O(1)',
                    'distractors' => ['O(log n)', 'O(n)'],
                    'explanation' => 'Uniform hashing and bounded load factor keep expected probe or chain length constant.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Bound the load factor before you insert', '1,000,000 keys at load 0.75 → about 1,300,000 buckets', 'Lookup stays constant until long chains appear'],
                    steps: [
                        'List the exact keys you must look up.',
                        'Choose a capacity that keeps the load factor low.',
                        'Resize before the chains grow long.',
                        'Measure the longest chain, not only the average.',
                    ],
                    pair: [
                        'avoid' => 'Iteration order used as the output order.',
                        'prefer' => 'An explicit sort when the key order matters.',
                    ],
                    tip: 'When lookups slow down, check the load factor before the hash function.',
                    glossary: [
                        'Load factor' => 'Stored entries divided by available buckets.',
                        'Collision' => 'Two different keys that map to the same bucket.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'recursion-and-backtracking',
                title: 'Recursion & Backtracking',
                lessonTitle: 'Recursion, the Call Stack, and Backtracking',
                description: 'Solve self-similar problems and explore choices systematically.',
                subject: 'Algorithms',
                category: 'algorithm-design',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Recursion is induction in code',
                introParagraph: 'A recursive function solves a smaller instance of the same problem and combines the result. Every call consumes stack space, so the base case and depth matter.',
                imageSrc: '/images/lessons/data-structures/recursion-backtracking.svg',
                imageAlt: 'Diagram of recursive call tree, base case, backtracking choices, and pruning',
                imageCaption: 'Backtracking explores a decision tree and undoes each choice on return.',
                sections: [
                    [
                        'heading' => 'Base cases and the call stack',
                        'body' => 'Every recursion needs a base case that terminates and a recursive case that moves toward it. Each call adds a frame with parameters and locals; deep recursion can overflow the stack. Tail recursion is not universally optimized. When depth is large, an explicit stack may be safer.',
                    ],
                    [
                        'heading' => 'Backtracking templates',
                        'body' => 'Choose an option, recurse, then undo the choice. Maintain a path or partial solution and record it when a goal is reached. Prune branches that cannot possibly succeed to avoid exponential work. The template applies to permutations, subsets, combinations, and constraint satisfaction.',
                    ],
                    [
                        'heading' => 'Memoization and recursion trees',
                        'body' => 'Draw the recursion tree to see repeated subproblems. If the same state appears many times, cache its result with memoization. Backtracking explores alternatives, while dynamic programming reuses overlapping subresults; recognising which pattern applies prevents exponential blowups.',
                    ],
                ],
                callout: 'Recursion is a proof by induction with stack frames.',
                objectives: ['Write recursion with correct base and progress cases', 'Implement backtracking with choice and undo', 'Recognize when memoization is needed'],
                takeaways: ['Missing progress toward the base case causes infinite recursion.', 'Backtracking must restore state after each branch.', 'Repeated states signal an opportunity for memoization.'],
                basicPairs: [
                    ['What two parts must every recursive function have?', 'A base case and a recursive case that makes progress toward it.'],
                    ['What does backtracking undo?', 'The most recent choice and its side effects before trying the next option.'],
                    ['When should recursion be replaced by an explicit stack?', 'When depth could exceed the call-stack limit or when the traversal must be paused.'],
                    ['What does pruning do in backtracking?', 'Skips branches that cannot lead to a valid solution, reducing the search space.'],
                ],
                mcq: [
                    'front' => 'What is the purpose of a base case in recursion?',
                    'correct' => 'To terminate the recursion',
                    'distractors' => ['To increase recursion depth', 'To cache results'],
                    'explanation' => 'The base case stops calls and returns a direct answer.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Check the depth before you recurse', '10,000 call frames → close to the default stack limit', 'A 2^n search tree needs pruning to finish'],
                    steps: [
                        'Write the base case first.',
                        'Make every call move closer to the base case.',
                        'Undo each choice before you try the next one.',
                        'Draw the recursion tree to find repeated states.',
                    ],
                    pair: [
                        'avoid' => 'Recursion on an input that can reach 100,000 frames.',
                        'prefer' => 'An explicit stack when the depth is unbounded.',
                    ],
                    tip: 'When the same state appears twice in the tree, cache it.',
                    glossary: [
                        'Base case' => 'The input where the function returns without another call.',
                        'Pruning' => 'Skipping a branch that cannot produce a valid answer.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'trees-and-traversals',
                title: 'Trees & Traversals',
                lessonTitle: 'Binary Trees, DFS, BFS, and Recursive Traversal',
                description: 'Navigate hierarchical data with the right traversal order.',
                subject: 'Algorithms',
                category: 'trees-graphs',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Trees encode hierarchy',
                introParagraph: 'A tree has nodes connected by edges with no cycles. Binary trees limit each node to two children, enabling compact representations and recursive algorithms.',
                imageSrc: '/images/lessons/data-structures/trees-traversals.svg',
                imageAlt: 'Diagram of a binary tree with preorder, inorder, postorder, and level-order traversal',
                imageCaption: 'Traversal order determines when a node is processed relative to its children.',
                sections: [
                    [
                        'heading' => 'Terminology and representation',
                        'body' => 'The root has no parent; leaves have no children. Depth is distance from the root, and height is the longest path down. Nodes can be represented with object references or arrays for complete trees. A binary tree is not automatically a binary search tree; ordering is a separate invariant.',
                    ],
                    [
                        'heading' => 'Depth-first traversals',
                        'body' => 'Preorder processes a node before its children, inorder processes left-node-right, and postorder processes children before the node. Inorder on a binary search tree yields sorted order. Recursive implementations are concise, but deep or skewed trees may require an explicit stack.',
                    ],
                    [
                        'heading' => 'Breadth-first traversal',
                        'body' => 'Level-order traversal uses a queue and processes nodes level by level. It finds the shortest path in an unweighted tree, supports level-based aggregation, and serialises trees. Track the queue size at each iteration to separate levels.',
                    ],
                ],
                callout: 'Traversal order determines what the tree can express.',
                objectives: ['Explain tree terminology and representations', 'Implement preorder, inorder, postorder, and level-order traversal', 'Choose iterative or recursive traversal by constraints'],
                takeaways: ['Inorder traversal of a BST is sorted.', 'Postorder is useful when children must be processed first.', 'BFS uses a queue and explores by level.'],
                basicPairs: [
                    ['Which traversal visits a binary search tree in sorted order?', 'Inorder traversal: left subtree, node, then right subtree, which visits a BST in sorted order.'],
                    ['Which traversal processes children before the parent?', 'Postorder traversal.'],
                    ['What data structure drives level-order traversal?', 'A queue, holding nodes level by level.'],
                    ['What is the height of a tree?', 'The number of edges on the longest path from the root to a leaf.'],
                ],
                mcq: [
                    'front' => 'Which traversal of a binary search tree yields sorted values?',
                    'correct' => 'Inorder',
                    'distractors' => ['Preorder', 'Postorder'],
                    'explanation' => 'Inorder visits the left subtree, node, then right subtree in ascending key order.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the nodes before you traverse', '1,000,000 nodes visited once → linear time', 'A skewed tree of the same size needs a deeper stack'],
                    steps: [
                        'Draw the tree with its root, leaves, and height.',
                        'Pick the visit order from the question asked.',
                        'Use a queue for level order and a stack for depth.',
                        'Test the empty tree and the single node.',
                    ],
                    pair: [
                        'avoid' => 'A traversal that assumes a balanced tree.',
                        'prefer' => 'A traversal that also works on a skewed tree.',
                    ],
                    tip: 'Inorder on a search tree gives sorted keys for free.',
                    glossary: [
                        'Inorder' => 'Visiting the left subtree, the node, then the right subtree.',
                        'Level order' => 'Visiting nodes one depth at a time with a queue.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'binary-search-trees-and-heaps',
                title: 'BSTs & Heaps',
                lessonTitle: 'Binary Search Trees, Balanced Trees, and Heaps',
                description: 'Maintain ordered data and priority access efficiently.',
                subject: 'Algorithms',
                category: 'trees-graphs',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Order enables fast search',
                introParagraph: 'A binary search tree keeps smaller keys left and larger keys right. A heap instead maintains only a partial order, giving fast access to the minimum or maximum.',
                imageSrc: '/images/lessons/data-structures/bst-heaps.svg',
                imageAlt: 'Diagram comparing a balanced BST, a skewed BST, and a binary min-heap',
                imageCaption: 'Balanced BSTs bound search depth; heaps prioritise the root.',
                sections: [
                    [
                        'heading' => 'BST operations',
                        'body' => 'Search, insert, and delete follow the ordering invariant. Average cost is O(log n) for a balanced tree, but a sorted insertion order creates a linked-list-shaped tree with O(n) operations. Deletion has three cases: leaf, one child, and two children, where the successor replaces the node.',
                    ],
                    [
                        'heading' => 'Balanced trees',
                        'body' => 'AVL and red-black trees rebalance after updates to guarantee O(log n) height. Database indexes often use B-trees, which store many keys per node to reduce disk reads. Understand whether a library\'s ordered map provides these guarantees before relying on performance.',
                    ],
                    [
                        'heading' => 'Heaps and priority queues',
                        'body' => 'A binary heap satisfies the heap property: every parent is smaller (min-heap) or larger (max-heap) than its children. Push and pop are O(log n), and peek is O(1). Heaps back priority queues, scheduling, and top-k problems. Heapify builds a heap in O(n).',
                    ],
                ],
                callout: 'A BST is fast only while it stays balanced.',
                objectives: ['Implement BST search, insertion, and deletion', 'Explain why balancing guarantees logarithmic height', 'Use heaps for priority and top-k problems'],
                takeaways: ['Sorted insertion can degenerate a naive BST.', 'Balanced trees guarantee O(log n) operations.', 'A heap is not fully sorted; only the root is guaranteed.'],
                basicPairs: [
                    ['What is the worst-case search cost in an unbalanced BST?', 'O(n), when the tree becomes a chain, because each search may visit every node on the path.'],
                    ['What does a min-heap guarantee?', 'The minimum element is at the root; children are not globally sorted, and only parent-child order is guaranteed.'],
                    ['What is the cost of heap push and pop?', 'O(log n).'],
                    ['Which tree structure is common for database indexes?', 'B-trees or B+ trees, which keep many keys per node to reduce I/O and keep lookups shallow.'],
                ],
                mcq: [
                    'front' => 'What does a min-heap guarantee?',
                    'correct' => 'The minimum element is at the root',
                    'distractors' => ['All elements are sorted', 'Every leaf is smaller than its parent'],
                    'explanation' => 'The heap property only orders each parent relative to its children.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the depth before you search', '1,000,000 sorted keys inserted in order → 1,000,000 deep', 'The same keys balanced → about 20 levels'],
                    steps: [
                        'Check the ordering invariant after each insert.',
                        'Compare the height with the logarithm of the node count.',
                        'Use a heap when you only need the smallest or largest item.',
                        'Test deletion with zero, one, and two children.',
                    ],
                    pair: [
                        'avoid' => 'Sorted input inserted into a plain search tree.',
                        'prefer' => 'A balanced tree or a shuffled insert order.',
                    ],
                    tip: 'A heap keeps the top item ready; it does not keep the list sorted.',
                    glossary: [
                        'Heap property' => 'Each parent is smaller, or larger, than its children.',
                        'Balanced tree' => 'A tree whose height stays logarithmic after updates.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'graphs-and-traversals',
                title: 'Graphs & Traversals',
                lessonTitle: 'Graphs: Representation, BFS, DFS, and Topological Order',
                description: 'Model relationships and traverse them without losing track of state.',
                subject: 'Algorithms',
                category: 'trees-graphs',
                estimatedMinutes: 36,
                lessonMinutes: 22,
                introHeading: 'Graphs generalise relationships',
                introParagraph: 'A graph is a set of vertices and edges. Directed, weighted, cyclic, and disconnected variants require different representations and algorithms.',
                imageSrc: '/images/lessons/data-structures/graphs-traversals.svg',
                imageAlt: 'Diagram of adjacency list, BFS layers, DFS recursion, and topological ordering',
                imageCaption: 'Adjacency lists suit sparse graphs; BFS and DFS expose different structure.',
                sections: [
                    [
                        'heading' => 'Representation',
                        'body' => 'An adjacency list stores neighbours per vertex and uses O(V + E) space, ideal for sparse graphs. An adjacency matrix uses O(V²) space but answers edge existence in O(1). Weighted edges store a weight alongside the destination. Always clarify whether the graph is directed before adding reverse edges.',
                    ],
                    [
                        'heading' => 'BFS and DFS',
                        'body' => 'BFS uses a queue and explores by distance, finding shortest paths in unweighted graphs. DFS uses recursion or a stack to explore deeply, supporting cycle detection, connected components, and topological sorting. Mark vertices when discovered to avoid revisiting and infinite loops.',
                    ],
                    [
                        'heading' => 'Topological order',
                        'body' => 'A topological sort orders a directed acyclic graph so every edge points forward. Kahn\'s algorithm repeatedly removes indegree-zero vertices; DFS records postorder and reverses it. If vertices remain after Kahn\'s algorithm, the graph contains a cycle and no topological order exists.',
                    ],
                ],
                callout: 'Model the graph before choosing the algorithm.',
                objectives: ['Choose adjacency list or matrix by density', 'Implement BFS and DFS with visited state', 'Detect cycles and produce topological order'],
                takeaways: ['BFS finds shortest unweighted paths; DFS explores structure.', 'Visited tracking is mandatory in cyclic graphs.', 'Topological sorting requires a directed acyclic graph.'],
                basicPairs: [
                    ['Which representation is best for a sparse graph?', 'An adjacency list, which uses O(V + E) space.'],
                    ['What does BFS find in an unweighted graph?', 'The shortest path in number of edges from the source.'],
                    ['How does Kahn\'s algorithm detect a cycle?', 'If fewer than all vertices are removed, the remaining vertices are in a cycle.'],
                    ['When does a topological order exist?', 'Only for a directed acyclic graph.'],
                ],
                mcq: [
                    'front' => 'Which algorithm finds shortest paths in an unweighted graph?',
                    'correct' => 'Breadth-first search',
                    'distractors' => ['Depth-first search', 'Binary search'],
                    'explanation' => 'BFS explores vertices in increasing distance from the source.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the edge count before you store the graph', '1,000,000 vertices with 3 edges each → 3,000,000 list entries', 'The same graph as a matrix → 1,000,000,000,000 cells'],
                    steps: [
                        'Decide whether the graph is directed and weighted.',
                        'Choose a list for sparse graphs and a matrix for dense ones.',
                        'Mark each vertex when you first see it.',
                        'Run a topological sort only on a directed acyclic graph.',
                    ],
                    pair: [
                        'avoid' => 'A traversal with no visited set on a cyclic graph.',
                        'prefer' => 'A visited set updated when a vertex is discovered.',
                    ],
                    tip: 'If a topological sort leaves vertices unplaced, the graph has a cycle.',
                    glossary: [
                        'Adjacency list' => 'Neighbours stored per vertex, using space in proportion to edges.',
                        'Topological order' => 'An order where every edge points forward.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'sorting-algorithms',
                title: 'Sorting Algorithms',
                lessonTitle: 'Sorting: Stability, Complexity, and Trade-offs',
                description: 'Understand the guarantees behind a sort rather than memorizing implementations.',
                subject: 'Algorithms',
                category: 'algorithm-design',
                estimatedMinutes: 36,
                lessonMinutes: 22,
                introHeading: 'Sorting exposes algorithmic trade-offs',
                introParagraph: 'Comparison sorts differ in average and worst-case time, memory, stability, and adaptivity. No single algorithm is best for every workload.',
                imageSrc: '/images/lessons/data-structures/sorting-algorithms.svg',
                imageAlt: 'Diagram comparing merge sort, quicksort, heapsort, and insertion sort',
                imageCaption: 'Divide-and-conquer sorts trade memory and worst-case guarantees.',
                sections: [
                    [
                        'heading' => 'Simple sorts',
                        'body' => 'Insertion sort is O(n²) worst case but fast on small or nearly sorted inputs and is stable. Selection sort minimizes swaps but is not stable. Bubble sort is mainly educational. These algorithms are useful for understanding invariants and for small partitions inside hybrid sorts.',
                    ],
                    [
                        'heading' => 'Divide-and-conquer sorts',
                        'body' => 'Merge sort splits, sorts, and merges in O(n log n) time with O(n) auxiliary space; it is stable and predictable. Quicksort partitions in place with O(n log n) average but O(n²) worst case and is not stable. Heapsort is O(n log n) in place but not stable and has poor cache locality.',
                    ],
                    [
                        'heading' => 'Stability and real-world sorting',
                        'body' => 'A stable sort preserves the relative order of equal keys, which matters for multi-key sorting. Python and Java use hybrid algorithms such as Timsort that exploit existing runs. For most application code, use the standard library and supply a correct comparator; optimize only after measuring.',
                    ],
                ],
                callout: 'Know the guarantees, not just the average case.',
                objectives: ['Compare sorting algorithms by time, space, and stability', 'Explain divide-and-conquer sorting', 'Choose a sort based on guarantees and data shape'],
                takeaways: ['Merge sort offers stable O(n log n) with extra memory.', 'Quicksort is fast in practice but has a quadratic worst case.', 'Library hybrid sorts usually outperform hand-written sorts.'],
                basicPairs: [
                    ['Which sorting algorithm is stable and O(n log n) worst case?', 'Merge sort.'],
                    ['Why is quicksort\'s worst case O(n²)?', 'Unbalanced partitions, often from poor pivot choices, reduce the problem size by only one each step.'],
                    ['What does stability mean in sorting?', 'Equal keys retain their original relative order.'],
                    ['When is insertion sort a good choice?', 'For small or nearly sorted arrays, where its low overhead and adaptivity win.'],
                ],
                mcq: [
                    'front' => 'Which sort is stable with O(n log n) worst-case time?',
                    'correct' => 'Merge sort',
                    'distractors' => ['Quicksort', 'Heapsort'],
                    'explanation' => 'Merge sort guarantees O(n log n) and preserves equal-key order.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Match the sort to the data before you sort', '1,000,000 random items → about 20,000,000 comparisons', 'Nearly sorted input with insertion sort → close to linear'],
                    steps: [
                        'Ask whether the output must keep equal keys in order.',
                        'Check the worst case that the data can produce.',
                        'Prefer the standard library sort with a clear comparator.',
                        'Measure before you write your own sort.',
                    ],
                    pair: [
                        'avoid' => 'A hand-written quicksort with the first item as pivot.',
                        'prefer' => 'The library sort, which already handles bad input.',
                    ],
                    tip: 'A stable sort keeps the earlier key order when two keys are equal.',
                    glossary: [
                        'Stable sort' => 'A sort that keeps equal items in their original order.',
                        'In place' => 'A sort that needs only a constant amount of extra memory.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'searching-two-pointers',
                title: 'Searching & Two Pointers',
                lessonTitle: 'Binary Search, Two Pointers, and Sliding Windows',
                description: 'Turn sorted order and monotonicity into logarithmic or linear scans.',
                subject: 'Algorithms',
                category: 'algorithm-design',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Order is information',
                introParagraph: 'Binary search exploits sorted data to halve the search space. Two pointers and sliding windows exploit order or monotonicity to avoid nested loops.',
                imageSrc: '/images/lessons/data-structures/searching-two-pointers.svg',
                imageAlt: 'Diagram of binary search bounds, two-pointer convergence, and a sliding window',
                imageCaption: 'Maintain a precise invariant while moving bounds or window edges.',
                sections: [
                    [
                        'heading' => 'Binary search invariants',
                        'body' => 'Maintain a range that contains the answer and shrink it while preserving the invariant. Use mid = low + (high - low) // 2 to avoid overflow in fixed-width languages. Decide whether the boundary is inclusive or exclusive and keep updates consistent. Binary search also applies to monotonic predicates, not only arrays.',
                    ],
                    [
                        'heading' => 'Two pointers',
                        'body' => 'On sorted data, move the left or right pointer based on a comparison to reach a target sum. In-place partitioning and deduplication use slow and fast pointers. The technique is O(n) after sorting, but sorting itself costs O(n log n).',
                    ],
                    [
                        'heading' => 'Sliding windows',
                        'body' => 'Expand the right edge, then shrink the left edge while the window violates its constraint. Track the best window and the state needed to evaluate it. Fixed-size windows are simpler; variable-size windows require a clear condition for shrinking and a correct update order.',
                    ],
                ],
                callout: 'Binary search is a loop invariant, not a guess.',
                objectives: ['Implement binary search with a precise invariant', 'Apply two pointers to sorted data', 'Solve variable-window problems in linear time'],
                takeaways: ['Binary search runs in O(log n) on a monotonic search space.', 'Two pointers reduce pair searches from O(n²) to O(n).', 'A sliding window must maintain a valid state at every step.'],
                basicPairs: [
                    ['What precondition does binary search require?', 'A sorted or monotonic search space where a predicate separates valid from invalid.'],
                    ['Why use low + (high - low) / 2?', 'It avoids integer overflow in languages with fixed-width integers.'],
                    ['When can two pointers find a pair sum?', 'When the array is sorted, allowing the pointers to move based on the current sum.'],
                    ['What must a sliding window maintain?', 'An invariant describing the current window, updated as the edges move.'],
                ],
                mcq: [
                    'front' => 'What is required for binary search over a predicate?',
                    'correct' => 'The predicate must be monotonic over the search space',
                    'distractors' => ['All values must be unique', 'The array must be unsorted and scanned from both ends'],
                    'explanation' => 'Monotonicity guarantees that once the predicate changes, it stays changed.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Sort first only when the order pays back', '1,000,000 items sorted → about 20,000,000 comparisons', 'Each binary search after that → about 20 probes'],
                    steps: [
                        'Confirm that the search space is sorted or monotonic.',
                        'Keep the answer inside a range you shrink each step.',
                        'Move one pointer per comparison in a two-pointer scan.',
                        'Check the bounds on an empty and a one-item input.',
                    ],
                    pair: [
                        'avoid' => 'A loop that narrows the range by one item each pass.',
                        'prefer' => 'A range that halves on every pass.',
                    ],
                    tip: 'Binary search works on any monotonic yes-or-no question, not only arrays.',
                    glossary: [
                        'Invariant' => 'A statement that stays true before and after each step.',
                        'Monotonic' => 'Changing in one direction only, never back.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'dynamic-programming',
                title: 'Dynamic Programming',
                lessonTitle: 'Dynamic Programming: States, Memoization, and Tabulation',
                description: 'Turn overlapping subproblems into polynomial-time solutions.',
                subject: 'Algorithms',
                category: 'algorithm-design',
                estimatedMinutes: 36,
                lessonMinutes: 22,
                introHeading: 'Define the state before the recurrence',
                introParagraph: 'Dynamic programming applies when a problem has overlapping subproblems and an optimal substructure. The hard part is defining a state that captures exactly what the future needs.',
                imageSrc: '/images/lessons/data-structures/dynamic-programming.svg',
                imageAlt: 'Diagram of a recursion tree with memoization and a bottom-up DP table',
                imageCaption: 'Memoization caches subproblem results; tabulation fills them in dependency order.',
                sections: [
                    [
                        'heading' => 'Identifying DP problems',
                        'body' => 'Look for choices at each step, repeated subproblems, and an optimal solution built from optimal subsolutions. Greedy algorithms also build locally, but they require a proof that local choices are globally safe. If the recursion tree repeats states, DP is a candidate.',
                    ],
                    [
                        'heading' => 'Memoization and tabulation',
                        'body' => 'Top-down memoization keeps recursion readable and caches results by state. Bottom-up tabulation fills a table in dependency order, often reducing overhead and enabling space optimization. Both require a correct base case and a state that does not omit necessary context.',
                    ],
                    [
                        'heading' => 'Classic patterns',
                        'body' => 'Fibonacci teaches state and space reduction. Knapsack introduces include-or-exclude decisions with capacity. Longest common subsequence uses a two-dimensional table. Edit distance and shortest paths extend the same ideas. Derive transitions from the definition rather than memorizing formulas.',
                    ],
                ],
                callout: 'Define the state before writing the recurrence.',
                objectives: ['Recognize overlapping subproblems and optimal substructure', 'Implement memoized and tabulated solutions', 'Derive transitions for classic DP problems'],
                takeaways: ['A state must contain everything the future depends on.', 'Memoization trades memory for avoided recomputation.', 'Space optimization is possible when only recent states are needed.'],
                basicPairs: [
                    ['What two properties suggest a DP solution?', 'Overlapping subproblems and optimal substructure.'],
                    ['What is the difference between memoization and tabulation?', 'Memoization caches recursive results; tabulation fills a table iteratively in dependency order.'],
                    ['Why is a correct state definition critical?', 'Missing information causes collisions between distinct subproblems and wrong answers.'],
                    ['How can Fibonacci use O(1) space?', 'Only the previous two values are needed to compute the next.'],
                ],
                mcq: [
                    'front' => 'What makes a problem suitable for dynamic programming?',
                    'correct' => 'Overlapping subproblems and optimal substructure',
                    'distractors' => ['It always has a greedy solution', 'Its input is sorted'],
                    'explanation' => 'DP reuses solutions to repeated subproblems and builds optimal solutions from them.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the states before you fill a table', 'A 1,000 by 1,000 table → 1,000,000 states', 'Memoized recursion visits each state once'],
                    steps: [
                        'Define the state in one sentence.',
                        'Write the base case for the smallest state.',
                        'Write the transition from smaller states.',
                        'Fill or cache in an order that has each dependency ready.',
                    ],
                    pair: [
                        'avoid' => 'A cache key that leaves out part of the state.',
                        'prefer' => 'A cache key that holds every value the answer depends on.',
                    ],
                    tip: 'If the recursion tree repeats a state, add a cache before you change the algorithm.',
                    glossary: [
                        'State' => 'The set of values that fully describes one subproblem.',
                        'Tabulation' => 'Filling a table from the smallest state upward.',
                    ],
                ),
            ),
        ];
    }
}
