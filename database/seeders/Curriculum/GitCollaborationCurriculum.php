<?php

namespace Database\Seeders\Curriculum;

class GitCollaborationCurriculum extends CourseCurriculum
{
    public function course(): array
    {
        return [
            'name' => 'Git, GitHub & Collaborative Engineering',
            'description' => 'Master version control from the object model to pull requests, releases, and repository hygiene. Build the habits that keep teams moving without losing work.',
            'module_title' => 'Collaborative Version Control',
            'module_description' => 'Twelve lessons covering Git internals, safe history editing, remote workflows, code review, release models, and repository hygiene.',
            'learner_badge_name' => 'Version Control & Collaboration Specialist',
            'learner_badge_description' => 'Completed all 12 lessons in Git, GitHub & Collaborative Engineering.',
        ];
    }

    public function categories(): array
    {
        return [
            [
                'name' => 'Version Control Fundamentals',
                'slug' => 'version-control',
                'description' => 'Commits, branches, merges, and the Git object model.',
                'sort_order' => 1,
            ],
            [
                'name' => 'Team Collaboration',
                'slug' => 'team-collaboration',
                'description' => 'Remotes, pull requests, reviews, and shared branches.',
                'sort_order' => 2,
            ],
            [
                'name' => 'Release Engineering',
                'slug' => 'release-engineering',
                'description' => 'Tags, release models, hooks, and repository hygiene.',
                'sort_order' => 3,
            ],
        ];
    }

    public function topics(): array
    {
        return [
            $this->topic(
                slug: 'git-mental-model',
                title: 'Git\'s Mental Model',
                lessonTitle: 'How Git Thinks: Snapshots, Objects, and References',
                description: 'Understand the object graph behind every commit, branch, and checkout.',
                subject: 'Version Control',
                category: 'version-control',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Git stores snapshots, not diffs',
                introParagraph: 'Every Git command makes more sense once you know what is stored: blobs for file contents, trees for directories, commits for snapshots, and refs that point at commits.',
                imageSrc: '/images/lessons/git-collaboration/git-mental-model.svg',
                imageAlt: 'Diagram of the working tree, index, commit graph, and branch refs',
                imageCaption: 'Changes move from the working tree to the index, then into an immutable commit graph.',
                sections: [
                    [
                        'heading' => 'The three areas',
                        'body' => 'The working tree is what you edit. The index, also called the staging area, holds the exact snapshot for the next commit. The repository stores committed objects. <code>git status</code> compares all three, which is why a file can be modified but not staged, or staged but not committed.',
                    ],
                    [
                        'heading' => 'Objects and the commit graph',
                        'body' => 'A blob stores file content and is named by a hash of that content. A tree maps names to blobs and other trees. A commit points to one tree, zero or more parent commits, and metadata such as author and message. Because objects are content-addressed, identical content is stored once.',
                    ],
                    [
                        'heading' => 'Branches are pointers, not folders',
                        'body' => 'A branch is a movable reference to a commit. <code>HEAD</code> usually points to the current branch, and checking out a commit directly gives you a detached HEAD. Commits made there still exist in the object graph, but no branch advances until you create or move one.',
                    ],
                ],
                callout: 'A branch is a bookmark; the commit graph is the book.',
                objectives: ['Describe the working tree, index, and repository', 'Explain blobs, trees, commits, and refs', 'Recognise a detached HEAD and recover from it'],
                takeaways: ['Git stores full snapshots as immutable objects.', 'Branches and HEAD are references into the commit graph.', 'Detached HEAD commits need a branch or tag to remain easy to find.'],
                basicPairs: [
                    ['What does a Git commit actually point to?', 'A tree object representing the project snapshot, plus parent commits and metadata such as author, timestamp, and message.'],
                    ['What is the index?', 'The staging area: the proposed next commit, holding the exact content and file set you have staged.'],
                    ['What is a detached HEAD?', 'A state where HEAD points directly at a commit instead of a branch, so new commits do not advance any branch.'],
                    ['Why is Git called content-addressed?', 'Objects are named by hashes of their content, so identical content resolves to the same object and tampering changes the hash.'],
                ],
                mcq: [
                    'front' => 'What does a Git commit actually point to?',
                    'correct' => 'A tree object plus parent commits and metadata',
                    'distractors' => ['A diff against the previous commit', 'A copy of the working directory'],
                    'explanation' => 'Commits reference a complete tree snapshot; diffs are calculated when needed.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the objects before you commit', 'A 1 MB file changed 100 times → 100 snapshots in history', 'Only the changed content is stored again'],
                    steps: [
                        'Look at the commit graph before you act.',
                        'Read a commit as a full snapshot of the tree.',
                        'Remember that branches are labels on commits.',
                        'Check where HEAD points before you move it.',
                    ],
                    pair: [
                        'avoid' => 'A branch treated as a folder of files.',
                        'prefer' => 'A branch read as a movable label on one commit.',
                    ],
                    tip: 'git log --graph shows the shape of history faster than any explanation.',
                    glossary: [
                        'Commit' => 'A saved snapshot plus its parents and message.',
                        'HEAD' => 'The pointer to the commit you are working on.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'staging-and-atomic-commits',
                title: 'Staging & Atomic Commits',
                lessonTitle: 'The Index in Practice: Staging, Diffing, and Atomic Commits',
                description: 'Shape a commit deliberately instead of dumping every change into it.',
                subject: 'Version Control',
                category: 'version-control',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Commit the change, not the afternoon',
                introParagraph: 'The staging area lets you choose exactly what goes into the next commit. Small, coherent commits are easier to review, revert, bisect, and understand months later.',
                imageSrc: '/images/lessons/git-collaboration/staging-atomic-commits.svg',
                imageAlt: 'Diagram showing unstaged changes, hunk staging, the index, and an atomic commit',
                imageCaption: 'Stage hunks deliberately so each commit tells one story.',
                sections: [
                    [
                        'heading' => 'Staging exactly what you mean',
                        'body' => '<code>git add -p</code> walks through hunks so you can stage part of a file. <code>git diff</code> shows unstaged changes, while <code>git diff --staged</code> shows what the next commit will contain. If you stage too much, <code>git restore --staged file</code> removes it from the index without touching your edits.',
                    ],
                    [
                        'heading' => 'Writing a commit message that survives',
                        'body' => 'Use an imperative subject under about 50 characters, leave a blank line, then explain why the change exists and what trade-offs it makes. Conventional prefixes such as <code>feat:</code>, <code>fix:</code>, and <code>refactor:</code> help automation, but clarity matters more than ceremony.',
                    ],
                    [
                        'heading' => 'Atomic commits and reviewability',
                        'body' => 'An atomic commit contains one logical change and leaves the project in a working state. Keep refactors separate from behaviour changes, and avoid mixing formatting churn with logic. Amend or reword only commits that have not been shared; rewriting public history creates work for everyone else.',
                    ],
                ],
                callout: 'If the subject line needs an and, the commit is probably two commits.',
                objectives: ['Stage selected hunks with confidence', 'Write clear, conventional commit messages', 'Split work into atomic, reviewable commits'],
                takeaways: ['The index is a deliberate selection, not a dumping ground.', 'A good message explains why, not just what changed.', 'Atomic commits make revert, review, and bisect dramatically easier.'],
                basicPairs: [
                    ['Which command stages only selected hunks of a file?', 'git add -p, which interactively lets you accept or skip each hunk.'],
                    ['What is the difference between git diff and git diff --staged?', 'git diff shows working-tree changes not yet staged; git diff --staged shows what is already in the index.'],
                    ['When is git commit --amend safe?', 'Only for commits that have not been pushed or shared with collaborators.'],
                    ['What makes a commit atomic?', 'It contains one logical change and leaves the repository in a consistent, working state.'],
                ],
                mcq: [
                    'front' => 'Which command stages only selected hunks?',
                    'correct' => 'git add -p',
                    'distractors' => ['git add .', 'git commit -a'],
                    'explanation' => 'The patch mode lets you choose hunks one at a time.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Split the work before you stage', '12 changed files in one commit → one review that hides intent', '3 focused commits → 3 clear reviews'],
                    steps: [
                        'Read the diff before you stage anything.',
                        'Stage whole files or single hunks with --patch.',
                        'Write the message for the why, not the what.',
                        'Commit one logical change at a time.',
                    ],
                    pair: [
                        'avoid' => 'One commit that mixes a rename, a fix, and a feature.',
                        'prefer' => 'One commit per logical change with its own message.',
                    ],
                    tip: 'If you cannot name the commit in one sentence, split it.',
                    glossary: [
                        'Index' => 'The staged snapshot that the next commit will record.',
                        'Hunk' => 'One block of changed lines inside a diff.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'history-inspection-and-recovery',
                title: 'History, Blame & Reflog',
                lessonTitle: 'Inspecting History and Recovering Lost Work',
                description: 'Read the commit graph confidently and rescue work that seems gone.',
                subject: 'Version Control',
                category: 'version-control',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'History is evidence, not decoration',
                introParagraph: 'A commit log is a debugging tool. The right query can show when a behaviour changed, who last touched a line, or which commit introduced a regression.',
                imageSrc: '/images/lessons/git-collaboration/history-reflog.svg',
                imageAlt: 'Diagram of log ranges, blame inspection, and reflog recovery',
                imageCaption: 'History commands answer different questions; the reflog rescues refs that moved.',
                sections: [
                    [
                        'heading' => 'Reading history: log, show, diff',
                        'body' => '<code>git log --oneline --graph</code> shows shape and order. Ranges such as <code>main..feature</code> show commits reachable from one side but not the other. <code>git show</code> displays a commit with its diff, and <code>git log -S term</code> finds commits that added or removed a string.',
                    ],
                    [
                        'heading' => 'Blame and pickaxe',
                        'body' => '<code>git blame</code> attributes each line to a commit, while <code>-w</code> ignores whitespace and <code>-C</code> follows moved code. Blame identifies the last change, not the original author or the reason. Pair it with <code>git show</code> and the pull request to understand intent.',
                    ],
                    [
                        'heading' => 'Reflog is your safety net',
                        'body' => 'The reflog records where HEAD and branches pointed locally. If a reset or rebase loses commits, <code>git reflog</code> reveals the previous position and <code>git reset --hard HEAD@{n}</code> restores it. Deleted branches can often be recovered the same way. Reflog entries expire, so it is not a backup strategy.',
                    ],
                ],
                callout: 'The reflog is the undo history for your refs — not a substitute for backups.',
                objectives: ['Query commit history with ranges and pickaxe search', 'Use blame and show together to investigate a change', 'Recover lost commits through the reflog'],
                takeaways: ['History ranges describe reachability, not wall-clock time.', 'Blame finds the last change; context explains the reason.', 'The reflog rescues moved refs before entries expire.'],
                basicPairs: [
                    ['A branch was deleted locally but its commits are missing. Which tool most directly finds them?', 'git reflog lists recent ref movements; you can reset or create a branch at the commit it shows.'],
                    ['What does git log -S do?', 'It finds commits that changed the number of occurrences of a string, useful for locating when code was introduced or removed.'],
                    ['What does main..feature mean?', 'Commits reachable from feature but not from main.'],
                    ['Does blame prove who wrote a line originally?', 'No. It shows the last commit that changed the line, which may be a refactor, move, or whitespace change.'],
                ],
                mcq: [
                    'front' => 'A local branch was deleted but its commits are still in the repository. Which tool most directly finds the previous position?',
                    'correct' => 'git reflog',
                    'distractors' => ['git status', 'git stash list'],
                    'explanation' => 'The reflog records where branches and HEAD have pointed locally.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate what you can recover', 'One reflog entry per HEAD move, kept 90 days by default', 'A lost commit stays reachable until the reflog expires'],
                    steps: [
                        'Read git log --oneline --graph first.',
                        'Search the reflog for the commit hash.',
                        'Show the lost commit before you restore it.',
                        'Create a branch at the commit to keep it.',
                    ],
                    pair: [
                        'avoid' => 'A reset to an old commit with no branch on the work.',
                        'prefer' => 'A branch created at the commit you want to keep.',
                    ],
                    tip: 'The reflog is local; a fresh clone has its own short history of moves.',
                    glossary: [
                        'Reflog' => 'A local log of where HEAD and branches have pointed.',
                        'Detached HEAD' => 'A state where HEAD points at a commit, not a branch.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'branching-fundamentals',
                title: 'Branches & Switching',
                lessonTitle: 'Branching Fundamentals: Create, Switch, and Track',
                description: 'Use cheap branches to isolate work and keep the main line stable.',
                subject: 'Version Control',
                category: 'version-control',
                estimatedMinutes: 30,
                lessonMinutes: 17,
                introHeading: 'Isolate work with a pointer',
                introParagraph: 'Because a branch is only a reference, creating one is nearly free. That low cost is the point: every task can have its own line of work without disturbing the default branch.',
                imageSrc: '/images/lessons/git-collaboration/branching-fundamentals.svg',
                imageAlt: 'Diagram of creating a feature branch, tracking a remote, and switching back',
                imageCaption: 'Branches isolate commits until you deliberately integrate them.',
                sections: [
                    [
                        'heading' => 'Creating and switching branches',
                        'body' => '<code>git switch -c feature/login</code> creates and checks out a branch in one step. Prefer <code>git switch</code> for branches and <code>git restore</code> for files; the older <code>git checkout</code> still works but overloads several meanings. Name branches by intent, such as <code>feat/checkout-v2</code> or <code>fix/session-expiry</code>.',
                    ],
                    [
                        'heading' => 'Tracking remote branches',
                        'body' => 'A local branch can track a remote branch so <code>git pull</code> and <code>git push</code> know their counterpart. <code>git branch -vv</code> shows tracking status and ahead/behind counts. Prune stale remote-tracking refs with <code>git fetch --prune</code>; deleting a remote branch does not automatically delete its local copy.',
                    ],
                    [
                        'heading' => 'Detached HEAD and worktrees',
                        'body' => 'Checking out a commit without a branch gives a detached HEAD. It is safe for inspection, but commits made there need a branch or tag to stay easy to find. For parallel work without switching, <code>git worktree add</code> checks out another branch into a separate directory sharing the same repository.',
                    ],
                ],
                callout: 'Branches are cheap; long-lived divergent branches are not.',
                objectives: ['Create and switch branches with clear naming', 'Set up and inspect remote tracking branches', 'Use worktrees to work in parallel safely'],
                takeaways: ['A branch is a movable pointer to a commit.', 'Tracking links local and remote branches for push and pull.', 'Detached HEAD commits survive but need a ref to remain discoverable.'],
                basicPairs: [
                    ['What happens when you commit in detached HEAD?', 'The commit is created in the object graph, but no branch advances; create a branch or tag to keep it findable.'],
                    ['What does an upstream branch enable?', 'It tells git pull and git push which remote branch to use and supports ahead/behind reporting.'],
                    ['What does git switch do?', 'It changes branches or creates one, with a narrower purpose than the overloaded git checkout.'],
                    ['Why use a worktree?', 'To check out a different branch into another directory without stashing or disturbing your current working tree.'],
                ],
                mcq: [
                    'front' => 'What happens when you commit while in detached HEAD?',
                    'correct' => 'The commit exists but no branch points to it',
                    'distractors' => ['Git refuses the commit', 'The commit is automatically merged into main'],
                    'explanation' => 'HEAD points directly at a commit, so a new branch or tag is needed to preserve easy access.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the branches you must keep', '20 open branches reviewed each week → 20 risk points', 'A branch merged in a day avoids most conflicts'],
                    steps: [
                        'Branch from the commit you will merge into.',
                        'Give the branch a name that states the change.',
                        'Track the upstream branch when you push.',
                        'Delete the branch after the merge.',
                    ],
                    pair: [
                        'avoid' => 'Work done directly on main with no branch.',
                        'prefer' => 'A short-lived branch merged back the same day.',
                    ],
                    tip: 'A branch name that reads like a sentence saves the reviewer time.',
                    glossary: [
                        'Tracking branch' => 'A local branch linked to one branch on a remote.',
                        'Fast-forward' => 'A merge that only moves the branch label forward.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'merging-strategies',
                title: 'Merging Strategies',
                lessonTitle: 'Merging: Fast-Forward, Three-Way, and Squash',
                description: 'Choose a merge shape that matches the history you want to keep.',
                subject: 'Version Control',
                category: 'version-control',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'The merge shape is a product decision',
                introParagraph: 'Git can record an integration in several ways. Fast-forward, merge commits, and squash merges produce different histories, and each changes how easy it is to review, revert, and bisect.',
                imageSrc: '/images/lessons/git-collaboration/merging-strategies.svg',
                imageAlt: 'Diagram comparing fast-forward, three-way, and squash merges',
                imageCaption: 'Pick a merge policy deliberately and apply it consistently.',
                sections: [
                    [
                        'heading' => 'Fast-forward versus three-way',
                        'body' => 'A fast-forward simply advances the target pointer when it has no new commits. A three-way merge creates a merge commit with two parents when both branches moved. <code>git merge --no-ff</code> forces a merge commit, preserving the branch as a visible unit even when fast-forward is possible.',
                    ],
                    [
                        'heading' => 'Squash merging',
                        'body' => 'Squash merging collapses all branch commits into one new commit on the target. It keeps the main history clean but discards individual commit boundaries, which hurts bisect and blame granularity. It works well for noisy work-in-progress branches; it works poorly when the commit sequence is itself meaningful.',
                    ],
                    [
                        'heading' => 'Choosing and enforcing a team policy',
                        'body' => 'Decide which merge method each repository allows and configure the hosting platform accordingly. Linear history with rebase requires discipline; merge commits preserve context but add noise. Whatever you choose, document it and protect the main branch so no one bypasses the policy.',
                    ],
                ],
                callout: 'The best merge strategy is the one your team can explain after an incident.',
                objectives: ['Distinguish fast-forward and three-way merges', 'Explain the trade-offs of squash merging', 'Choose a consistent repository merge policy'],
                takeaways: ['Fast-forward preserves a linear history without a merge commit.', 'Merge commits preserve branch context and integration points.', 'Squash merges simplify history at the cost of commit granularity.'],
                basicPairs: [
                    ['What does git merge --no-ff guarantee?', 'A merge commit is created even when a fast-forward would have been possible.'],
                    ['What information does a merge commit preserve?', 'The integration point and the two parent histories, showing that a branch was merged as a unit.'],
                    ['When can a fast-forward merge happen?', 'When the target branch has no commits that are not already in the source branch.'],
                    ['What is the main cost of squash merging?', 'Individual commits disappear from the main history, reducing bisect and blame precision.'],
                ],
                mcq: [
                    'front' => 'What does git merge --no-ff guarantee?',
                    'correct' => 'A merge commit is created even when fast-forward is possible',
                    'distractors' => ['The merge is aborted on conflict', 'All branch commits are squashed into one automatically'],
                    'explanation' => 'The flag forces a merge commit to preserve the branch integration point.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the commits before you merge', '40 commits on a branch → one merge commit or a linear replay', 'A three-way merge needs the common ancestor'],
                    steps: [
                        'Fetch and read the target branch first.',
                        'Choose fast-forward, merge commit, or squash by policy.',
                        'Resolve conflicts in the merge commit, never by force.',
                        'Run the tests on the merged result.',
                    ],
                    pair: [
                        'avoid' => 'A squash that loses the reason for each commit.',
                        'prefer' => 'A merge commit that keeps the branch history readable.',
                    ],
                    tip: 'Squash a noisy branch; keep the merge commit when the steps matter.',
                    glossary: [
                        'Merge commit' => 'A commit with two parents that joins two histories.',
                        'Squash' => 'Combining a branch into one commit before merging.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'resolving-merge-conflicts',
                title: 'Resolving Merge Conflicts',
                lessonTitle: 'Resolving Merge Conflicts Without Losing Work',
                description: 'Understand conflict markers and resolve them with evidence.',
                subject: 'Version Control',
                category: 'version-control',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Conflicts are questions, not failures',
                introParagraph: 'A conflict means two branches changed the same region in incompatible ways. Git cannot choose the correct business behaviour, so it stops and asks you to combine the intent of both sides.',
                imageSrc: '/images/lessons/git-collaboration/merge-conflicts.svg',
                imageAlt: 'Diagram of conflict markers, ours and theirs, and a resolved file',
                imageCaption: 'Read both sides, combine their intent, then test the result.',
                sections: [
                    [
                        'heading' => 'Why conflicts happen',
                        'body' => 'Conflicts occur when both sides edit overlapping lines, rename or delete the same file, or change file modes. Non-overlapping edits merge automatically. Binary files cannot be text-merged, so one version must be chosen or regenerated. A conflict is localized; the rest of the merge may already be staged.',
                    ],
                    [
                        'heading' => 'Reading conflict markers',
                        'body' => 'Git writes <code>&lt;&lt;&lt;&lt;&lt;&lt;&lt; HEAD</code>, <code>=======</code>, and <code>&gt;&gt;&gt;&gt;&gt;&gt;&gt; branch</code> around the competing regions. HEAD is your current side; the other label is the side being merged. Do not simply pick ours or theirs — edit the region so the final file preserves both intended behaviours.',
                    ],
                    [
                        'heading' => 'Resolve, test, and finish',
                        'body' => 'Edit the file, remove the markers, then <code>git add</code> it to mark the conflict resolved. Run the relevant tests before committing the merge. If the merge is going badly, <code>git merge --abort</code> restores the pre-merge state when possible. Enable <code>rerere</code> if you repeatedly resolve the same conflicts.',
                    ],
                ],
                callout: 'A conflict is Git asking a question; never answer it by deleting both sides.',
                objectives: ['Explain when and why merge conflicts occur', 'Read conflict markers and combine both intents', 'Complete or abort a conflicted merge safely'],
                takeaways: ['Conflicts are localized to overlapping changes.', 'Resolve by understanding intent, not by blindly choosing a side.', 'Test before committing the merge result.'],
                basicPairs: [
                    ['What does git merge --abort do?', 'It attempts to restore the working tree and index to the state before the merge started.'],
                    ['What does HEAD represent in conflict markers?', 'Your current branch — the side you were on when you started the merge.'],
                    ['How do you mark a file as resolved?', 'Edit out the markers, stage the file with git add, then commit the merge.'],
                    ['What does rerere automate?', 'Reuse of recorded conflict resolutions, so the same conflict is resolved the same way again.'],
                ],
                mcq: [
                    'front' => 'What does git merge --abort do?',
                    'correct' => 'Restores the pre-merge state when possible',
                    'distractors' => ['Deletes the source branch', 'Commits the conflict markers'],
                    'explanation' => 'It stops the merge and tries to return the working tree to its prior state.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the conflict hunks before you start', 'One conflict per overlapping change → often fewer than 5', 'A full branch replay can conflict many times'],
                    steps: [
                        'Read both sides of each conflict hunk.',
                        'Keep the intended behaviour, not one side by habit.',
                        'Remove every conflict marker before you continue.',
                        'Run the tests after the merge ends.',
                    ],
                    pair: [
                        'avoid' => 'Both sides pasted together until the file compiles.',
                        'prefer' => 'One clear result that keeps the behaviour both sides wanted.',
                    ],
                    tip: 'When in doubt, open the version from each branch side by side.',
                    glossary: [
                        'Conflict' => 'Two changes to the same lines that Git cannot combine.',
                        'Marker' => 'The <<<<<<<, =======, and >>>>>>> lines left in the file.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'rebasing-and-cherry-picking',
                title: 'Rebase & Cherry-Pick',
                lessonTitle: 'Rewriting History Locally: Rebase and Cherry-Pick',
                description: 'Clean up local commits without rewriting shared history.',
                subject: 'Version Control',
                category: 'version-control',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Rewrite your own history, not everyone else\'s',
                introParagraph: 'Rebase replays commits onto a new base, producing a linear history with new commit hashes. It is a powerful way to tidy local work and a dangerous way to disrupt collaborators when used on shared branches.',
                imageSrc: '/images/lessons/git-collaboration/rebasing-cherry-pick.svg',
                imageAlt: 'Diagram of rebasing commits onto a new base and cherry-picking one commit',
                imageCaption: 'Rebase moves a sequence; cherry-pick copies a single commit.',
                sections: [
                    [
                        'heading' => 'What rebase actually does',
                        'body' => 'Rebase finds the common ancestor, rewinds your branch, applies your commits one by one onto the new base, and moves the branch pointer. Each replayed commit gets a new hash because its parent changed. The result is linear, but it is a rewrite — never rebase a branch other people are building on.',
                    ],
                    [
                        'heading' => 'Interactive rebase',
                        'body' => '<code>git rebase -i main</code> opens a todo list where you can reword, edit, squash, fixup, or drop commits. This is how you turn a messy work-in-progress branch into a clean reviewable sequence before opening a pull request. Resolve conflicts commit by commit and continue with <code>git rebase --continue</code>.',
                    ],
                    [
                        'heading' => 'Cherry-pick and force-with-lease',
                        'body' => 'Cherry-pick copies the changes from one commit onto the current branch, creating a new commit with a different hash. It is useful for backporting a fix to a release branch. When pushing rewritten local history, prefer <code>--force-with-lease</code> over <code>--force</code> so you do not overwrite someone else\'s new commits.',
                    ],
                ],
                callout: 'Rebase your own commits; merge other people\'s.',
                objectives: ['Explain how rebase changes commit hashes', 'Clean a branch with interactive rebase', 'Backport a commit with cherry-pick safely'],
                takeaways: ['Rebase produces a new commit sequence based on a different parent.', 'Interactive rebase is a local cleanup tool, not a shared-history tool.', 'Cherry-pick copies a change; it does not preserve the original commit identity.'],
                basicPairs: [
                    ['Why must you avoid rebasing a shared branch?', 'It rewrites commits others may have based work on, forcing them to reconcile divergent histories.'],
                    ['What is the difference between rebase and cherry-pick?', 'Rebase replays a sequence onto a new base; cherry-pick copies a single commit onto the current branch.'],
                    ['Why does a rebased commit get a new hash?', 'Its parent changed, and the commit hash includes the parent and tree content.'],
                    ['Why use --force-with-lease instead of --force?', 'It refuses the push if the remote moved unexpectedly, protecting collaborators\' commits.'],
                ],
                mcq: [
                    'front' => 'Why must you avoid rebasing a shared branch?',
                    'correct' => 'It rewrites commits other people may have based work on',
                    'distractors' => ['It deletes the remote branch', 'It squashes every commit automatically'],
                    'explanation' => 'Rebasing replaces commits with new hashes, creating divergent history for collaborators.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the commits to replay', '30 commits replayed onto main → 30 new hashes', 'Each replay can conflict on its own'],
                    steps: [
                        'Rebase only a branch nobody else has pulled.',
                        'Fetch the base branch before you start.',
                        'Fix each conflict as the replay stops.',
                        'Run the tests after the replay ends.',
                    ],
                    pair: [
                        'avoid' => 'A rebase of a branch that other people already pull.',
                        'prefer' => 'A rebase of your local branch before you push it.',
                    ],
                    tip: 'Cherry-pick copies one commit; rebase replays a whole range.',
                    glossary: [
                        'Rebase' => 'Replaying commits onto a new base commit.',
                        'Cherry-pick' => 'Copying one commit onto the current branch.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'undoing-changes-safely',
                title: 'Undo Without Losing Work',
                lessonTitle: 'Undoing Changes Safely: Restore, Reset, Revert, and Stash',
                description: 'Pick the undo command that matches what you actually want to change.',
                subject: 'Version Control',
                category: 'version-control',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Undo is a family of commands, not one button',
                introParagraph: 'The right undo depends on where the change lives: the working tree, the index, a local commit, or a commit already published. Choosing the wrong one can discard work or rewrite history others depend on.',
                imageSrc: '/images/lessons/git-collaboration/undoing-changes.svg',
                imageAlt: 'Diagram mapping restore, reset, revert, and stash to different undo goals',
                imageCaption: 'Match the command to the layer you want to undo.',
                sections: [
                    [
                        'heading' => 'Working tree and staging undo',
                        'body' => '<code>git restore file</code> discards unstaged edits in the working tree. <code>git restore --staged file</code> unstages but keeps the edits. <code>git clean -n</code> previews untracked files that <code>git clean -f</code> would delete; untracked files are not recoverable through the reflog.',
                    ],
                    [
                        'heading' => 'Reset moves the branch pointer',
                        'body' => '<code>git reset --soft HEAD~1</code> keeps changes staged, <code>--mixed</code> keeps them unstaged, and <code>--hard</code> discards both index and working-tree changes. Reset is a local history operation. If the commit was pushed, resetting and force-pushing rewrites shared history.',
                    ],
                    [
                        'heading' => 'Revert and stash',
                        'body' => '<code>git revert</code> creates a new commit that undoes an earlier one, which is the safe choice for published history. For merge commits, specify the parent with <code>-m</code>. <code>git stash</code> temporarily shelves uncommitted work; apply or pop it later. Stash is a convenience, not a backup, and it does not survive a lost repository.',
                    ],
                ],
                callout: 'Reset rewrites your local branch; revert writes a new commit others can pull.',
                objectives: ['Choose restore, reset, revert, or stash for a given undo goal', 'Explain the three reset modes', 'Undo published commits without rewriting shared history'],
                takeaways: ['Restore targets files; reset targets refs; revert targets history with a new commit.', 'Hard reset discards uncommitted work irreversibly.', 'Stash is temporary storage, not durable backup.'],
                basicPairs: [
                    ['Which command safely undoes a commit that is already pushed?', 'git revert, because it adds a new commit that reverses the change instead of rewriting history.'],
                    ['What is the difference between reset --soft and --hard?', 'Soft moves the branch pointer and leaves changes staged; hard also resets the index and working tree, discarding changes.'],
                    ['Does git restore recover untracked deleted files?', 'No. Untracked files are not in Git history, so they cannot be restored by restore or reflog.'],
                    ['What does git stash pop do?', 'Applies the most recent stash and removes it from the stash list if the apply succeeds.'],
                ],
                mcq: [
                    'front' => 'Which command safely undoes a commit that is already pushed?',
                    'correct' => 'git revert',
                    'distractors' => ['git reset --hard', 'git commit --amend'],
                    'explanation' => 'Revert creates a new commit that reverses the change, preserving shared history.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Choose the tool by whether the commit is shared', 'A pushed commit reverted → one new commit', 'A local commit reset → the reflog keeps the old one'],
                    steps: [
                        'Decide whether the commit reached other people.',
                        'Use restore for a file in the working tree.',
                        'Use revert for a commit that is already shared.',
                        'Use reset only on local work you can afford to drop.',
                    ],
                    pair: [
                        'avoid' => 'A hard reset on a branch other people use.',
                        'prefer' => 'A revert commit that keeps the shared history.',
                    ],
                    tip: 'Stash is for a quick pause, not for keeping work for a week.',
                    glossary: [
                        'Revert' => 'A new commit that reverses an earlier change.',
                        'Stash' => 'Saved changes set aside from the working tree.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'remotes-forks-and-upstreams',
                title: 'Remotes, Forks & Upstreams',
                lessonTitle: 'Remote Workflows: Fetch, Pull, Push, Forks, and Upstreams',
                description: 'Keep local and shared repositories in sync without surprise merges.',
                subject: 'Version Control',
                category: 'team-collaboration',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Synchronisation should be explicit',
                introParagraph: 'A remote is a named URL with its own branches. Fetch brings remote objects and refs into your repository; pull is fetch plus an integration step. Knowing the difference prevents accidental merges and makes offline work predictable.',
                imageSrc: '/images/lessons/git-collaboration/remotes-forks-upstreams.svg',
                imageAlt: 'Diagram of origin, upstream, fetch, pull, and push flows',
                imageCaption: 'Fetch updates remote-tracking refs; pull also integrates them into your branch.',
                sections: [
                    [
                        'heading' => 'Remotes and tracking branches',
                        'body' => '<code>git remote -v</code> lists names and URLs. <code>git fetch origin</code> downloads new objects and updates <code>origin/main</code> without touching your working tree. <code>git pull</code> fetches and then merges or rebases depending on configuration. <code>git branch -vv</code> shows which local branch tracks which remote.',
                    ],
                    [
                        'heading' => 'Fork and upstream workflow',
                        'body' => 'A fork is a server-side copy under your account. Clone your fork as <code>origin</code>, add the original repository as <code>upstream</code>, and fetch it before starting work. Push feature branches to your fork and open a pull request against upstream. Sync your fork by fetching upstream and fast-forwarding your main branch.',
                    ],
                    [
                        'heading' => 'Push safely',
                        'body' => '<code>git push -u origin branch</code> sets upstream tracking on the first push. Push tags explicitly with <code>--tags</code> or by name. Protected branches reject direct pushes; use pull requests. When you must replace remote history, use <code>--force-with-lease</code> so the push fails if the remote moved since your last fetch.',
                    ],
                ],
                callout: 'git pull is fetch plus merge; know which one you actually want.',
                objectives: ['Distinguish fetch from pull', 'Work with fork and upstream remotes', 'Push branches and rewritten history safely'],
                takeaways: ['Fetch never changes your working tree; it updates remote-tracking refs.', 'Forks separate your write access from the canonical repository.', 'Force-with-lease protects against overwriting unseen remote work.'],
                basicPairs: [
                    ['Which command updates remote-tracking refs without changing your working tree?', 'git fetch.'],
                    ['What is origin, and what is upstream in a fork workflow?', 'Origin is your fork; upstream is the original repository you sync from and propose changes to.'],
                    ['What does git push -u do?', 'Pushes the branch and sets its upstream tracking reference for future push and pull commands.'],
                    ['Why is --force-with-lease safer than --force?', 'It refuses to overwrite the remote if it has commits you have not fetched.'],
                ],
                mcq: [
                    'front' => 'Which command updates remote-tracking refs without changing your working tree?',
                    'correct' => 'git fetch',
                    'distractors' => ['git pull', 'git merge'],
                    'explanation' => 'Fetch downloads objects and updates remote-tracking branches but does not integrate them.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the remotes before you push', '1 fork plus 1 upstream → 2 remotes to keep straight', 'Each fetch updates remote-tracking branches only'],
                    steps: [
                        'List the remotes and their URLs first.',
                        'Fetch before you compare local and remote.',
                        'Push to the remote that owns the branch.',
                        'Set the upstream once and reuse it.',
                    ],
                    pair: [
                        'avoid' => 'A force push to a shared branch.',
                        'prefer' => 'A force-with-lease push on your own branch.',
                    ],
                    tip: 'Fetch shows you what changed without touching your work.',
                    glossary: [
                        'Remote-tracking branch' => 'A local copy of where a remote branch was last seen.',
                        'Upstream' => 'The remote branch your local branch pushes to and pulls from.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'pull-requests-and-code-review',
                title: 'Pull Requests & Code Review',
                lessonTitle: 'Pull Requests, Reviews, and Protected Branches',
                description: 'Make review fast with small diffs and clear intent.',
                subject: 'Version Control',
                category: 'team-collaboration',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'A pull request is a conversation with a diff',
                introParagraph: 'The diff shows what changed; the description explains why. Reviewers need both. Small, focused pull requests get better feedback and are less likely to sit unread for days.',
                imageSrc: '/images/lessons/git-collaboration/pull-requests-review.svg',
                imageAlt: 'Diagram of a pull request lifecycle from branch to review to protected merge',
                imageCaption: 'Small changes, clear context, and automated checks make review effective.',
                sections: [
                    [
                        'heading' => 'Opening a reviewable pull request',
                        'body' => 'Keep the change scoped to one concern. Write a description covering the problem, the approach, risks, and how to test it. Link the issue, include screenshots for UI changes, and call out migrations or feature flags. Draft pull requests are useful for early feedback without signalling readiness.',
                    ],
                    [
                        'heading' => 'Reviewing well',
                        'body' => 'Prioritise correctness, security, data loss, and test coverage, then readability. Distinguish blocking issues from optional nits so the author knows what must change. Ask questions rather than issuing commands, and review the change rather than the person. Approve only when you would be comfortable shipping it.',
                    ],
                    [
                        'heading' => 'Protected branches and required checks',
                        'body' => 'Protect the main branch with required reviews, passing status checks, and no direct pushes. CODEOWNERS routes reviews to the right team. A merge queue can run checks against the combined result before merging. Avoid rubber-stamp approvals; a required review that nobody performs is worse than no gate at all.',
                    ],
                ],
                callout: 'Review the change, not the author; keep the diff small enough to deserve a careful review.',
                objectives: ['Write a pull request that reviewers can act on', 'Give specific, prioritised review feedback', 'Configure branch protection and required checks'],
                takeaways: ['Scope and context determine review quality more than reviewer effort.', 'Separate blocking findings from optional suggestions.', 'Automated gates should support human judgement, not replace it.'],
                basicPairs: [
                    ['What most improves review quality?', 'Small, focused pull requests with a clear problem statement, testing notes, and limited scope.'],
                    ['How should you distinguish blocking feedback from nits?', 'Label blocking issues clearly and mark optional suggestions as nits so the author knows what must change.'],
                    ['What does a required status check enforce?', 'The pull request cannot merge until the named automated check passes on the current commit.'],
                    ['Why are CODEOWNERS useful?', 'They automatically request reviews from the people responsible for the affected paths.'],
                ],
                mcq: [
                    'front' => 'What most improves review quality?',
                    'correct' => 'Small, focused pull requests with context',
                    'distractors' => ['Large pull requests with many unrelated changes', 'Approving without reading to keep velocity'],
                    'explanation' => 'Focused diffs and clear intent let reviewers reason carefully and give useful feedback.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Size the change before you open it', '400 changed lines → a review that gets careful reading', '1,200 changed lines → comments on style, not design'],
                    steps: [
                        'Keep the pull request under about 400 lines.',
                        'Write what changed and why in the description.',
                        'Ask for the review you need, not for approval.',
                        'Answer each comment or mark it resolved.',
                    ],
                    pair: [
                        'avoid' => 'A pull request that mixes a refactor and a fix.',
                        'prefer' => 'A small pull request with one purpose.',
                    ],
                    tip: 'A protected branch that requires one review stops most accidental merges.',
                    glossary: [
                        'Protected branch' => 'A branch whose rules block direct pushes and force pushes.',
                        'Review' => 'A read of a proposed change before it merges.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'branching-models-and-releases',
                title: 'Branching Models & Releases',
                lessonTitle: 'Branching Models, Semantic Versioning, and Releases',
                description: 'Pick a branching model that fits your release cadence.',
                subject: 'Version Control',
                category: 'release-engineering',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'A branching model is a coordination cost',
                introParagraph: 'Every long-lived branch adds merge work. The right model depends on how often you deploy, how many supported versions you maintain, and how much risk your team can absorb.',
                imageSrc: '/images/lessons/git-collaboration/branching-models-releases.svg',
                imageAlt: 'Diagram comparing trunk-based development, release branches, tags, and semantic versions',
                imageCaption: 'Deployment cadence and support policy should drive branch shape.',
                sections: [
                    [
                        'heading' => 'Trunk-based development and GitHub flow',
                        'body' => 'In trunk-based development, branches are short-lived and main stays deployable. Feature flags hide incomplete work. GitHub flow is similar: branch from main, open a pull request, merge, deploy. These models reduce merge conflicts and keep integration continuous, but they demand strong automated testing.',
                    ],
                    [
                        'heading' => 'GitFlow and release branches',
                        'body' => 'GitFlow uses long-lived develop, release, and hotfix branches. It can help when you ship versioned software on a slower cadence or must support multiple releases. The cost is merge overhead and divergence. Use release branches only when you genuinely maintain older versions in parallel.',
                    ],
                    [
                        'heading' => 'Tags, semantic versioning, and changelogs',
                        'body' => 'An annotated tag marks a release commit and can carry a message and signature. Semantic versioning communicates compatibility: MAJOR for breaking changes, MINOR for backward-compatible features, PATCH for fixes. Generate changelogs from conventional commits, but edit them for humans before publishing.',
                    ],
                ],
                callout: 'A branching model is a coordination cost, not a badge of maturity.',
                objectives: ['Compare trunk-based, GitHub flow, and GitFlow', 'Tag and version a release with semantic versioning', 'Produce useful release notes from history'],
                takeaways: ['Short-lived branches reduce integration risk.', 'Release branches are justified by supported-version needs, not habit.', 'Semantic versions are a promise about compatibility.'],
                basicPairs: [
                    ['Which change requires a major version bump under semantic versioning?', 'A backwards-incompatible API change.'],
                    ['When is GitFlow a reasonable choice?', 'When you maintain multiple released versions or have a slower, versioned release cadence that needs release and hotfix branches.'],
                    ['What is an annotated tag?', 'A tag object with its own message, tagger, and optional signature, rather than a bare pointer to a commit.'],
                    ['Why keep main deployable in trunk-based development?', 'So integration is continuous and any commit can become a release without a stabilization branch.'],
                ],
                mcq: [
                    'front' => 'Which change requires a major version bump under semantic versioning?',
                    'correct' => 'A backwards-incompatible API change',
                    'distractors' => ['A new backward-compatible feature', 'A bug fix with no API change'],
                    'explanation' => 'MAJOR signals that consumers must adapt to a breaking change.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the changes since the last tag', '12 commits with 1 breaking change → major version', 'Only fixes since the tag → patch version'],
                    steps: [
                        'Group the changes since the last release.',
                        'Decide major, minor, or patch from the changes.',
                        'Tag the release commit with the version.',
                        'Write the notes for the people who upgrade.',
                    ],
                    pair: [
                        'avoid' => 'A version number raised without a changelog.',
                        'prefer' => 'A tag, notes, and a version that match the changes.',
                    ],
                    tip: 'A breaking change always raises the major number, even if the code is small.',
                    glossary: [
                        'Semantic versioning' => 'A major.minor.patch version where each part has a fixed meaning.',
                        'Tag' => 'A fixed label on one commit, often a release.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'repository-hygiene-and-git-hooks',
                title: 'Repository Hygiene & Git Hooks',
                lessonTitle: 'Hygiene at Scale: Ignore Rules, Secrets, Hooks, and Large Files',
                description: 'Automate the checks that keep a repository clean and safe.',
                subject: 'Version Control',
                category: 'release-engineering',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Prevent the mistakes you would rather not clean up',
                introParagraph: 'A repository accumulates whatever the team allows. Ignore rules, secret scanning, hooks, and large-file handling keep it fast, safe, and reviewable.',
                imageSrc: '/images/lessons/git-collaboration/repository-hygiene.svg',
                imageAlt: 'Diagram of ignore rules, secret scanning, Git hooks, and large-file handling',
                imageCaption: 'Local hooks catch mistakes early; CI enforces the rules for everyone.',
                sections: [
                    [
                        'heading' => 'Ignore rules and secret prevention',
                        'body' => '<code>.gitignore</code> excludes build output, dependencies, and local environment files. Negation patterns can re-include specific files, but a tracked file ignores new ignore rules until removed from the index. Never commit credentials or private keys. If a secret is committed, rotate it first, then purge history; deleting the file in a later commit is not enough.',
                    ],
                    [
                        'heading' => 'Git hooks that pay for themselves',
                        'body' => 'A pre-commit hook can run formatting, linting, and secret checks; commit-msg can validate the message format; pre-push can run fast tests. Hooks live in <code>.git/hooks</code> by default and are not cloned, so share them through a framework or a configured hooks path. Client-side hooks can be skipped, so CI must enforce the same rules.',
                    ],
                    [
                        'heading' => 'Large files and repository health',
                        'body' => 'Git stores every version of every tracked file, so large binaries bloat clones permanently. Use Git LFS for assets that must live with the code, or store them in object storage. Shallow and sparse checkouts help large monorepos. Run <code>git gc</code> periodically and investigate repositories that grow unexpectedly.',
                    ],
                ],
                callout: 'Hooks are reminders, CI is enforcement — you need both.',
                objectives: ['Write effective ignore rules and prevent secret commits', 'Install shared Git hooks for formatting and validation', 'Handle large files without bloating repository history'],
                takeaways: ['Ignoring a file does not remove it from history once tracked.', 'Client-side hooks improve feedback but cannot be the only policy.', 'Large binaries belong in LFS or external storage, not ordinary history.'],
                basicPairs: [
                    ['Why are client-side hooks insufficient as a team policy?', 'They must be installed per clone and can be skipped; CI must enforce the same checks for everyone.'],
                    ['A secret was committed. What is the first action?', 'Rotate or revoke the secret immediately, then purge it from history and audit for misuse.'],
                    ['Does adding a file to .gitignore remove it from the repository?', 'No. If it is already tracked, it stays tracked until removed from the index with git rm --cached.'],
                    ['When should you use Git LFS?', 'For large binary assets that must be versioned with the repository but would bloat ordinary Git history.'],
                ],
                mcq: [
                    'front' => 'Why are client-side Git hooks insufficient as a team policy?',
                    'correct' => 'They must be installed per clone and can be skipped',
                    'distractors' => ['They cannot read staged files', 'They only run on a central server at push time'],
                    'explanation' => 'Local hooks are optional and uninstallable, so CI enforcement is required.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count what must never reach the remote', 'One committed secret → one credential to rotate', 'One 200 MB file → permanent repository weight'],
                    steps: [
                        'List the files that must stay out of Git.',
                        'Add ignore rules before the first commit.',
                        'Scan the staged diff for secrets.',
                        'Move large files to storage, not history.',
                    ],
                    pair: [
                        'avoid' => 'A local hook as the only check against secrets.',
                        'prefer' => 'A local hook plus a CI check that blocks the merge.',
                    ],
                    tip: 'A secret pushed once counts as leaked, even if you delete it next commit.',
                    glossary: [
                        'Ignore rule' => 'A pattern that tells Git not to track a path.',
                        'Hook' => 'A script Git runs at a fixed point, such as before a commit.',
                    ],
                ),
            ),
        ];
    }
}
