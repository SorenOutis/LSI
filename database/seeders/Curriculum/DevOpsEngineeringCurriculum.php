<?php

namespace Database\Seeders\Curriculum;

class DevOpsEngineeringCurriculum extends CourseCurriculum
{
    public function course(): array
    {
        return [
            'name' => 'DevOps & CI/CD Engineering',
            'description' => 'Build delivery pipelines that are fast, repeatable, and safe: containers, infrastructure as code, testing gates, deployments, and observability.',
            'module_title' => 'DevOps Delivery',
            'module_description' => 'Twelve lessons covering flow, containers, Kubernetes, IaC, CI, quality gates, artifacts, release strategies, configuration, SLOs, DevSecOps, and platforms.',
            'learner_badge_name' => 'DevOps & Delivery Engineer',
            'learner_badge_description' => 'Completed all 12 lessons in DevOps & CI/CD Engineering.',
        ];
    }

    public function categories(): array
    {
        return [
            [
                'name' => 'Delivery Foundations',
                'slug' => 'devops-foundations',
                'description' => 'Culture, flow, platform engineering, and incidents.',
                'sort_order' => 1,
            ],
            [
                'name' => 'Containers & IaC',
                'slug' => 'containers-iac',
                'description' => 'Docker, Kubernetes, and infrastructure as code.',
                'sort_order' => 2,
            ],
            [
                'name' => 'Pipelines & Releases',
                'slug' => 'pipelines-releases',
                'description' => 'CI, quality gates, artifacts, environments, and deployment strategies.',
                'sort_order' => 3,
            ],
            [
                'name' => 'Reliability & Security',
                'slug' => 'devops-reliability',
                'description' => 'Observability, SLOs, and DevSecOps.',
                'sort_order' => 4,
            ],
        ];
    }

    public function topics(): array
    {
        return [
            $this->topic(
                slug: 'devops-culture-and-value-stream',
                title: 'DevOps Culture & Flow',
                lessonTitle: 'DevOps Culture, Flow, and the Value Stream',
                description: 'Improve delivery by shortening feedback loops and limiting work in progress.',
                subject: 'DevOps',
                category: 'devops-foundations',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'DevOps is a flow problem',
                introParagraph: 'DevOps combines culture, automation, measurement, and sharing to move changes safely from idea to production. The unit of improvement is the value stream, not an individual team.',
                imageSrc: '/images/lessons/devops-engineering/devops-culture.svg',
                imageAlt: 'Diagram of a value stream, feedback loops, and DORA delivery metrics',
                imageCaption: 'Short feedback loops improve both delivery speed and stability.',
                sections: [
                    [
                        'heading' => 'Culture and feedback',
                        'body' => 'DevOps culture favours shared ownership, psychological safety, and learning from failure. Blameless postmortems replace blame with systemic fixes. Cross-functional teams own a service from code through operations, reducing handoffs that hide context and slow feedback.',
                    ],
                    [
                        'heading' => 'Value streams and flow',
                        'body' => 'Map the steps from request to customer value and measure lead time, cycle time, and percentage of time in active work. Limit work in progress to reduce queueing. The largest delays usually sit between teams, not inside them, so optimise handoffs and approvals before adding more capacity.',
                    ],
                    [
                        'heading' => 'Delivery metrics',
                        'body' => 'The DORA metrics are lead time for changes, deployment frequency, change failure rate, and time to restore service. Together they prevent gaming speed against stability. Use them as trends for learning, never as individual performance targets.',
                    ],
                ],
                callout: 'Speed and stability improve together when feedback loops are short.',
                objectives: ['Explain DevOps culture and shared ownership', 'Map a value stream and identify queueing delays', 'Use DORA metrics as improvement signals'],
                takeaways: ['Optimise the whole flow, not a single team\'s utilization.', 'Work in progress limits reduce wait time.', 'Metrics are for learning, not ranking people.'],
                basicPairs: [
                    ['Which DORA metric measures recovery from failure?', 'Time to restore service, often called mean time to restore.'],
                    ['What is lead time for changes?', 'The time from code commit to running in production.'],
                    ['Why limit work in progress?', 'It reduces queueing, context switching, and the time work waits for attention.'],
                    ['What makes a postmortem blameless?', 'It focuses on systemic conditions and actions rather than individual fault.'],
                ],
                mcq: [
                    'front' => 'Which DORA metric measures recovery from failure?',
                    'correct' => 'Time to restore service',
                    'distractors' => ['Deployment frequency', 'Lead time for changes'],
                    'explanation' => 'Time to restore captures how quickly service is recovered after a failure.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Measure the flow before you change the culture', 'One change → 3 days of waiting and 2 hours of work', 'The wait is the first thing to measure'],
                    steps: [
                        'Map the steps from idea to production.',
                        'Mark the wait time at each step.',
                        'Find the slowest wait.',
                        'Shorten that step first.',
                    ],
                    pair: [
                        'avoid' => 'A team rewarded for the number of deployments.',
                        'prefer' => 'A team measured by the time to restore service.',
                    ],
                    tip: 'A long wait before review is a process problem, not a people problem.',
                    glossary: [
                        'Value stream' => 'Every step from a request to a running change.',
                        'Lead time' => 'The time from a request to the change in production.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'containers-and-docker',
                title: 'Containers & Docker',
                lessonTitle: 'Containers, Images, and Production Dockerfiles',
                description: 'Build small, secure images that behave the same everywhere.',
                subject: 'DevOps',
                category: 'containers-iac',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'An image is a build artifact',
                introParagraph: 'A container is an isolated process with its own filesystem view. The image packages the application and its dependencies, and the Dockerfile is the reproducible recipe for that image.',
                imageSrc: '/images/lessons/devops-engineering/containers-docker.svg',
                imageAlt: 'Diagram of image layers, a multi-stage Docker build, and a container runtime',
                imageCaption: 'Multi-stage builds keep build tools out of the runtime image.',
                sections: [
                    [
                        'heading' => 'Images, layers, and registries',
                        'body' => 'Images are built from layered filesystem instructions, and unchanged layers are cached. A registry stores and distributes images by tag or digest. Tags are mutable; a digest pins exact content. Sign and scan images before promoting them, and never bake secrets into a layer.',
                    ],
                    [
                        'heading' => 'Writing a production Dockerfile',
                        'body' => 'Start from a minimal, maintained base image. Use multi-stage builds to compile in one stage and copy only artifacts into the runtime. Run as a non-root user, pin dependency versions, and combine package installation with cleanup in one layer. Add a health check and a clear entrypoint.',
                    ],
                    [
                        'heading' => 'Runtime behaviour',
                        'body' => 'Containers are ephemeral: write persistent data to volumes, not the container filesystem. Configure through environment variables and mounted secrets. Set CPU and memory limits, expose only required ports, and send logs to stdout for collection. Handle SIGTERM for graceful shutdown.',
                    ],
                ],
                callout: 'A container is not a small VM; it is a process with boundaries.',
                objectives: ['Explain image layers, tags, and registries', 'Write a multi-stage, non-root Dockerfile', 'Run containers with durable data and graceful shutdown'],
                takeaways: ['Pin image digests for reproducible deployments.', 'Multi-stage builds reduce size and attack surface.', 'Persistent data belongs in volumes, not container layers.'],
                basicPairs: [
                    ['What does a multi-stage build reduce?', 'The final image size and attack surface by excluding build tools and intermediate files.'],
                    ['Why pin an image digest instead of a tag?', 'Tags can move; a digest identifies exact immutable content.'],
                    ['Why run a container as non-root?', 'It limits the impact of a process compromise inside the container.'],
                    ['Where should container logs go?', 'To stdout and stderr so the runtime or platform can collect them.'],
                ],
                mcq: [
                    'front' => 'What is the main benefit of a multi-stage Docker build?',
                    'correct' => 'A smaller runtime image without build tools',
                    'distractors' => ['Faster network transfer only', 'It removes the need for a registry'],
                    'explanation' => 'Only required artifacts are copied into the final stage, reducing size and attack surface.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the image size before you push', 'A build image with the full toolchain → 1.2 GB', 'A two-stage build → 120 MB'],
                    steps: [
                        'Build in one stage and run the result in the next.',
                        'Pin the base image tag.',
                        'Run the container as a non-root user.',
                        'Add a health check the platform can call.',
                    ],
                    pair: [
                        'avoid' => 'A latest tag on the base image in production.',
                        'prefer' => 'A pinned digest or version tag.',
                    ],
                    tip: 'A smaller image pulls faster and has fewer packages to patch.',
                    glossary: [
                        'Image' => 'A fixed set of files and settings that starts a container.',
                        'Layer' => 'One cached step in an image build.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'kubernetes-basics',
                title: 'Kubernetes Fundamentals',
                lessonTitle: 'Kubernetes: Pods, Deployments, Services, and Probes',
                description: 'Operate workloads through declarative desired state.',
                subject: 'DevOps',
                category: 'containers-iac',
                estimatedMinutes: 36,
                lessonMinutes: 22,
                introHeading: 'Kubernetes reconciles reality to declarations',
                introParagraph: 'You submit desired state to the API server and controllers continuously reconcile actual state toward it. Understanding objects and controllers is more important than memorising kubectl commands.',
                imageSrc: '/images/lessons/devops-engineering/kubernetes-basics.svg',
                imageAlt: 'Diagram of the Kubernetes control plane, nodes, pods, deployments, and services',
                imageCaption: 'Controllers watch desired state and create or replace pods to match it.',
                sections: [
                    [
                        'heading' => 'Control plane and nodes',
                        'body' => 'The control plane runs the API server, scheduler, and controller manager, backed by etcd. Nodes run the kubelet and container runtime. The scheduler places pods based on resources and constraints. Losing etcd means losing cluster state, so back it up and protect it.',
                    ],
                    [
                        'heading' => 'Workloads and probes',
                        'body' => 'A pod is the smallest deployable unit and can contain multiple tightly coupled containers. A Deployment manages ReplicaSets and rolling updates; a StatefulSet provides stable identity for stateful workloads. Liveness, readiness, and startup probes decide restart and traffic eligibility, and misconfigured probes cause outages.',
                    ],
                    [
                        'heading' => 'Services, configuration, and storage',
                        'body' => 'A Service gives pods a stable virtual IP and load balances across matching endpoints. Ingress exposes HTTP routes. ConfigMaps hold non-sensitive configuration and Secrets hold sensitive data, though Secrets still need encryption and access control. PersistentVolumeClaims request durable storage independent of pod lifecycle.',
                    ],
                ],
                callout: 'Kubernetes is a reconciliation loop, not a deployment script.',
                objectives: ['Explain control-plane and node responsibilities', 'Choose workload controllers and configure probes', 'Expose and configure applications with Services and ConfigMaps'],
                takeaways: ['Controllers continuously reconcile desired and actual state.', 'Readiness controls traffic; liveness controls restarts.', 'Stateful workloads need stable identity and durable storage.'],
                basicPairs: [
                    ['Which object provides a stable virtual IP for a set of pods?', 'A Service.'],
                    ['What does a readiness probe control?', 'Whether a pod receives traffic from a Service.'],
                    ['What is the difference between a Deployment and a StatefulSet?', 'Deployments manage interchangeable pods; StatefulSets provide stable identity and ordering for stateful workloads.'],
                    ['Why back up etcd?', 'It stores cluster state; losing it can make the cluster unrecoverable, so etcd snapshots are backed up and tested with regular restore drills.'],
                ],
                mcq: [
                    'front' => 'Which Kubernetes object provides a stable virtual IP for pods?',
                    'correct' => 'A Service',
                    'distractors' => ['A ConfigMap', 'A Namespace'],
                    'explanation' => 'Services load balance traffic across matching pod endpoints behind a stable address.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the pods before you size the cluster', '12 pods that need 2 cores each → 24 cores of requests', 'The scheduler places each pod on a node with room'],
                    steps: [
                        'Write the requests and limits for each pod.',
                        'Set a readiness probe and a liveness probe.',
                        'Expose the pods through one service.',
                        'Roll out a new image and watch the probes.',
                    ],
                    pair: [
                        'avoid' => 'A liveness probe that restarts a pod that is only slow.',
                        'prefer' => 'A readiness probe for traffic and a liveness probe for deadlocks.',
                    ],
                    tip: 'A pod without a readiness probe gets traffic before it is ready.',
                    glossary: [
                        'Pod' => 'The smallest unit a cluster schedules, with one or more containers.',
                        'Probe' => 'A check the cluster runs to learn whether a pod is ready or alive.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'infrastructure-as-code',
                title: 'Infrastructure as Code',
                lessonTitle: 'Infrastructure as Code and GitOps',
                description: 'Make environments reproducible and changes reviewable.',
                subject: 'DevOps',
                category: 'containers-iac',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Environments should be rebuilt, not repaired',
                introParagraph: 'Infrastructure as code treats servers, networks, and platform configuration as versioned source. GitOps extends the idea by using Git as the source of truth for continuous reconciliation.',
                imageSrc: '/images/lessons/devops-engineering/infrastructure-as-code.svg',
                imageAlt: 'Diagram of declarative infrastructure, plan and apply, state, and GitOps reconciliation',
                imageCaption: 'Declarative code and automated reconciliation replace manual environment changes.',
                sections: [
                    [
                        'heading' => 'Declarative infrastructure',
                        'body' => 'Tools such as Terraform, CloudFormation, and Pulumi declare the desired end state. The tool computes a plan and applies the difference. Remote state with locking prevents concurrent corruption. Modules package reusable patterns, but every abstraction adds a learning and upgrade cost.',
                    ],
                    [
                        'heading' => 'Environments and promotion',
                        'body' => 'Separate state and credentials per environment. Promote the same configuration through stages rather than rebuilding it by hand. Detect drift and reconcile deliberately, because manual console changes undermine reproducibility. Review plans for destructive changes before approval.',
                    ],
                    [
                        'heading' => 'GitOps',
                        'body' => 'In GitOps, a repository is the source of truth and an agent continuously reconciles the cluster or environment to it. Pull-based deployment avoids giving the pipeline long-lived cluster credentials. Branch protection and review become deployment controls, and rollback is a revert.',
                    ],
                ],
                callout: 'The pipeline should be the only path to production.',
                objectives: ['Write declarative infrastructure with remote state', 'Promote changes consistently across environments', 'Apply GitOps reconciliation and rollback'],
                takeaways: ['State is sensitive and must be locked and encrypted.', 'Manual changes create drift and undermine repeatability.', 'GitOps makes deployment policy reviewable in Git.'],
                basicPairs: [
                    ['What is GitOps?', 'Using Git as the source of truth, with an automated agent reconciling environments to the declared state.'],
                    ['Why use remote state locking?', 'It prevents concurrent applies from corrupting shared infrastructure state.'],
                    ['What is drift?', 'A mismatch between declared infrastructure and what actually exists, often caused by manual changes.'],
                    ['Why review a plan before applying?', 'It reveals destructive or unexpected changes before they affect production.'],
                ],
                mcq: [
                    'front' => 'What is GitOps?',
                    'correct' => 'Git as source of truth reconciled automatically',
                    'distractors' => ['Storing application logs in Git', 'A manual deployment checklist'],
                    'explanation' => 'An agent continuously reconciles the environment to the state declared in Git.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the resources before you apply', '50 resources tracked by hand → 50 chances to drift', 'A Git commit → one reviewed plan'],
                    steps: [
                        'Describe the target state in code.',
                        'Keep the state in a locked backend.',
                        'Apply through a pipeline, not a laptop.',
                        'Reconcile drift on a fixed schedule.',
                    ],
                    pair: [
                        'avoid' => 'A console change made after the code was applied.',
                        'prefer' => 'Every change declared in code and applied by the pipeline.',
                    ],
                    tip: 'A Git diff is the review; a plan is the proof.',
                    glossary: [
                        'GitOps' => 'Using Git as the single source of the deployed state.',
                        'Drift' => 'A live resource that no longer matches the code.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'ci-pipelines',
                title: 'Continuous Integration Pipelines',
                lessonTitle: 'Continuous Integration: Build, Test, and Fast Feedback',
                description: 'Integrate small changes continuously with a pipeline developers trust.',
                subject: 'DevOps',
                category: 'pipelines-releases',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'CI is a feedback system',
                introParagraph: 'Continuous integration means merging small changes frequently and validating each one automatically. A slow or flaky pipeline trains developers to ignore failures, which defeats the purpose.',
                imageSrc: '/images/lessons/devops-engineering/ci-pipelines.svg',
                imageAlt: 'Diagram of a CI pipeline with build, test, scan, and artifact stages',
                imageCaption: 'Fast, deterministic checks on every change keep the main branch releasable.',
                sections: [
                    [
                        'heading' => 'Pipeline stages and triggers',
                        'body' => 'A pipeline typically builds, runs fast tests, performs deeper checks, and publishes an artifact. Trigger on pull requests and protected branches. Run the fastest, most deterministic checks first so developers get feedback in minutes. Cache dependencies, not build outputs that must be reproducible.',
                    ],
                    [
                        'heading' => 'Reproducible builds',
                        'body' => 'Pin tool and dependency versions, use hermetic build environments, and avoid relying on developer machine state. Build once and reuse the artifact across stages. Record the commit, pipeline run, and artifact digest so a deployment can be traced back to source.',
                    ],
                    [
                        'heading' => 'Branch strategy and merge queues',
                        'body' => 'Trunk-based development with short-lived branches reduces merge pain. Required status checks protect the main branch. A merge queue tests the combined result before merging, preventing semantic conflicts that pass individually. Keep the pipeline duration visible and improve it like product latency.',
                    ],
                ],
                callout: 'A pipeline that takes an hour is a batch system, not feedback.',
                objectives: ['Design a fast, staged CI pipeline', 'Make builds reproducible and traceable', 'Use protected branches and merge queues'],
                takeaways: ['Fast feedback is a feature of the pipeline.', 'Build once and promote the artifact, do not rebuild per environment.', 'Required checks only help if they are reliable.'],
                basicPairs: [
                    ['What is the primary purpose of CI?', 'Integrating and validating small changes quickly so the main branch stays healthy.'],
                    ['Why build once and promote the artifact?', 'It ensures the exact tested bits are deployed rather than a freshly rebuilt, potentially different artifact.'],
                    ['What does a merge queue solve?', 'It tests the combined result of queued changes before merging, catching semantic conflicts.'],
                    ['Why cache dependencies rather than build outputs?', 'Dependency caches are safe and speed up installs; build outputs must remain reproducible and traceable.'],
                ],
                mcq: [
                    'front' => 'What is the primary purpose of continuous integration?',
                    'correct' => 'Validate small changes quickly and keep the main branch healthy',
                    'distractors' => ['Deploy every commit to production without staging or approval gates', 'Replace all testing with monitoring'],
                    'explanation' => 'CI integrates and validates frequently, providing fast feedback.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the pipeline time before you add steps', '10 minutes of waiting per push → 50 minutes a day for a team of 5', 'Parallel jobs cut the longest stage'],
                    steps: [
                        'Run the fastest checks first.',
                        'Cache the dependencies between runs.',
                        'Fail on the first broken stage.',
                        'Keep the whole pipeline under ten minutes.',
                    ],
                    pair: [
                        'avoid' => 'A pipeline that runs the full suite on every push with no cache.',
                        'prefer' => 'A fast check first and the full suite after it.',
                    ],
                    tip: 'A pipeline that takes longer than a coffee break gets bypassed.',
                    glossary: [
                        'CI' => 'Building and checking each change soon after it is pushed.',
                        'Cache' => 'Work reused from an earlier run.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'testing-and-quality-gates',
                title: 'Testing & Quality Gates',
                lessonTitle: 'Test Strategy and Quality Gates That Hold',
                description: 'Catch regressions at the cheapest layer without blocking delivery.',
                subject: 'DevOps',
                category: 'pipelines-releases',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Tests are a portfolio',
                introParagraph: 'Unit, integration, contract, and end-to-end tests catch different defects at different costs. A balanced portfolio gives confidence without making every change wait for a full-system run.',
                imageSrc: '/images/lessons/devops-engineering/testing-quality-gates.svg',
                imageAlt: 'Diagram of the test pyramid, contract tests, and pipeline quality gates',
                imageCaption: 'Push checks to the cheapest layer that can catch the defect.',
                sections: [
                    [
                        'heading' => 'The test pyramid and contracts',
                        'body' => 'Many fast unit tests cover logic; fewer integration tests verify adapters and databases; a small number of end-to-end tests prove critical journeys. Contract tests catch drift between services without deploying the whole system. Test behaviour through stable interfaces so refactoring does not rewrite the suite.',
                    ],
                    [
                        'heading' => 'Quality gates',
                        'body' => 'Gates typically include formatting, linting, type checks, unit and integration tests, dependency and secret scanning, and image scanning. Make each gate specific and fast enough to trust. Coverage thresholds can prevent regression but should not be gamed; a high percentage of weak assertions is not quality.',
                    ],
                    [
                        'heading' => 'Flaky tests and test data',
                        'body' => 'Flaky tests erode confidence faster than missing tests. Quarantine them, assign an owner, and fix the root cause: time, randomness, shared state, or ordering. Generate isolated test data and avoid depending on a shared staging database that other teams mutate concurrently.',
                    ],
                ],
                callout: 'A gate that everyone bypasses is not a gate.',
                objectives: ['Balance unit, integration, contract, and end-to-end tests', 'Design specific, enforceable quality gates', 'Diagnose and eliminate flaky tests'],
                takeaways: ['The cheapest test that catches the defect wins.', 'Contract tests protect service boundaries.', 'Flaky tests are defects in the test system.'],
                basicPairs: [
                    ['Which test catches API contract drift?', 'A consumer-driven contract test between the consumer and provider.'],
                    ['Why quarantine flaky tests?', 'To keep the pipeline trustworthy while the root cause is fixed, without silently ignoring failures.'],
                    ['What is the main risk of a coverage threshold?', 'Teams may add low-value tests to hit the number rather than verifying behaviour.'],
                    ['Why avoid shared mutable staging data?', 'Concurrent changes make tests order-dependent and failures hard to reproduce.'],
                ],
                mcq: [
                    'front' => 'Which test type best catches API contract drift?',
                    'correct' => 'Consumer-driven contract tests',
                    'distractors' => ['Unit tests of internal helpers', 'Manual exploratory testing only'],
                    'explanation' => 'Contract tests verify that consumer expectations still match the provider\'s responses.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the gates before you trust a merge', '3 required checks → 3 ways to block a bad change', '1 warning that nobody reads → no protection'],
                    steps: [
                        'Require the tests that catch real regressions.',
                        'Keep each gate fast and repeatable.',
                        'Make a failing gate block the merge.',
                        'Review the gate list each quarter.',
                    ],
                    pair: [
                        'avoid' => 'A flaky test marked as allowed to fail.',
                        'prefer' => 'A failing test that blocks the merge until it is fixed.',
                    ],
                    tip: 'A gate that can be bypassed without a record is not a gate.',
                    glossary: [
                        'Quality gate' => 'A check that must pass before a change continues.',
                        'Flaky test' => 'A test that passes and fails without a code change.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'artifact-management',
                title: 'Artifacts & Supply Chain',
                lessonTitle: 'Artifact Management, Provenance, and Supply-Chain Security',
                description: 'Ship immutable, verifiable artifacts from build to production.',
                subject: 'DevOps',
                category: 'pipelines-releases',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'The artifact is the unit of trust',
                introParagraph: 'If every environment rebuilds from source, the thing you tested is not the thing you deploy. Artifact repositories, digests, signatures, and provenance make the delivery chain verifiable.',
                imageSrc: '/images/lessons/devops-engineering/artifact-management.svg',
                imageAlt: 'Diagram of artifact repository, immutable versions, signing, and provenance',
                imageCaption: 'Immutable artifacts plus signatures and provenance close the trust gap.',
                sections: [
                    [
                        'heading' => 'Repositories and immutable versions',
                        'body' => 'Store build outputs in a controlled artifact repository with retention and access policy. Use immutable semantic versions or digests, and promote the same artifact through environments. Do not overwrite released versions; consumers must be able to resolve exactly what was tested.',
                    ],
                    [
                        'heading' => 'SBOM, provenance, and signing',
                        'body' => 'A software bill of materials lists components and versions. Provenance records how and where an artifact was built. Signing with a key or keyless identity lets deployment verify origin and integrity. SLSA provides a maturity model for increasing build trust.',
                    ],
                    [
                        'heading' => 'Dependency and image security',
                        'body' => 'Scan dependencies and images for known vulnerabilities, and monitor continuously because new CVEs appear after build time. Pin versions, review transitive dependencies, and define an exception process with owners and expiry. Block deployment of unsigned or unscanned artifacts at admission.',
                    ],
                ],
                callout: 'Build once, promote the same artifact.',
                objectives: ['Manage immutable artifacts and promotion', 'Generate SBOMs, provenance, and signatures', 'Integrate dependency and image scanning into delivery'],
                takeaways: ['Rebuilding per environment breaks traceability.', 'Signatures and provenance let deployment verify what it runs.', 'Vulnerability scanning is continuous, not a one-time gate.'],
                basicPairs: [
                    ['Why build once and promote the same artifact?', 'It guarantees the tested bits are exactly what reaches production.'],
                    ['What is an SBOM?', 'A software bill of materials listing the components and versions in an artifact.'],
                    ['What does artifact signing provide?', 'Verifiable origin and integrity, allowing deployment to reject tampered or untrusted artifacts.'],
                    ['Why must scanning continue after build?', 'New vulnerabilities are disclosed later, so an artifact that was clean at build time may become vulnerable.'],
                ],
                mcq: [
                    'front' => 'Why build an artifact once and promote it?',
                    'correct' => 'To deploy exactly the bits that were tested',
                    'distractors' => ['To avoid using a repository', 'To make each environment rebuild from source'],
                    'explanation' => 'Promotion preserves identity and traceability across environments.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the artifacts before you promote', '1 image built once and promoted → 1 thing to trace', 'A rebuild per environment → 3 different builds'],
                    steps: [
                        'Build once and give the artifact a unique version.',
                        'Store it in one registry with access control.',
                        'Promote the same artifact to each environment.',
                        'Record the digest that reached production.',
                    ],
                    pair: [
                        'avoid' => 'A rebuild of the same commit for each environment.',
                        'prefer' => 'One artifact promoted through every environment.',
                    ],
                    tip: 'An artifact you cannot trace to a commit is a risk in every audit.',
                    glossary: [
                        'Artifact' => 'The built file or image that a deployment runs.',
                        'Registry' => 'The store that holds versioned artifacts.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'deployment-strategies',
                title: 'Deployment Strategies',
                lessonTitle: 'Rolling, Blue-Green, and Canary Deployments',
                description: 'Release change gradually with a tested path back.',
                subject: 'DevOps',
                category: 'pipelines-releases',
                estimatedMinutes: 36,
                lessonMinutes: 22,
                introHeading: 'Deployment is not release',
                introParagraph: 'Deployment puts code into an environment; release exposes it to users. Separating the two with feature flags and progressive delivery limits the blast radius of a bad change.',
                imageSrc: '/images/lessons/devops-engineering/deployment-strategies.svg',
                imageAlt: 'Diagram comparing rolling, blue-green, and canary deployments with feature flags',
                imageCaption: 'Progressive exposure and automated verification contain bad releases.',
                sections: [
                    [
                        'heading' => 'Rolling, blue-green, and canary',
                        'body' => 'A rolling deployment replaces instances gradually and needs backward-compatible changes. Blue-green runs two environments and switches traffic, enabling fast rollback but doubling capacity. Canary sends a small percentage of traffic to the new version and expands only if metrics stay healthy.',
                    ],
                    [
                        'heading' => 'Database changes',
                        'body' => 'Use expand-and-contract migrations: add compatible schema and code first, backfill, switch reads, then remove old structures in a later release. Never deploy a destructive migration before all running code stops using the old shape. Test migrations against production-sized data and keep a rollback plan.',
                    ],
                    [
                        'heading' => 'Verification and rollback',
                        'body' => 'Automate smoke tests and compare error rate, latency, and saturation against the baseline. Define abort criteria before the release. Rollback must be practiced and fast; feature flags can disable behaviour without redeploying. Record which version is live and who approved the change.',
                    ],
                ],
                callout: 'Deploy and release are different decisions.',
                objectives: ['Compare rolling, blue-green, and canary releases', 'Plan backward-compatible database migrations', 'Automate release verification and rollback'],
                takeaways: ['Progressive delivery limits the blast radius.', 'Database changes need expand-and-contract sequencing.', 'Rollback is a tested capability, not a hope.'],
                basicPairs: [
                    ['Which strategy limits blast radius to a percentage of traffic?', 'A canary deployment.'],
                    ['What is an expand-and-contract migration?', 'Adding backward-compatible schema first, migrating data and code, then removing old structures later.'],
                    ['Why use feature flags?', 'They separate deployment from release and allow disabling behaviour without redeploying.'],
                    ['What is blue-green deployment?', 'Running old and new environments side by side and switching traffic between them.'],
                ],
                mcq: [
                    'front' => 'Which deployment strategy exposes a change to a small percentage of traffic first?',
                    'correct' => 'Canary',
                    'distractors' => ['Blue-green', 'Recreate'],
                    'explanation' => 'Canary gradually expands traffic only when the new version stays healthy.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the exposure before you release', '1% of traffic to a canary → 1% of users see a fault', 'A full rollout sends it to everyone at once'],
                    steps: [
                        'Ship to a small share of traffic first.',
                        'Watch the error rate and the latency.',
                        'Increase the share in clear steps.',
                        'Keep a one-step rollback ready.',
                    ],
                    pair: [
                        'avoid' => 'A full rollout with no measured check.',
                        'prefer' => 'A canary that grows only while it stays healthy.',
                    ],
                    tip: 'A blue-green switch is fast to reverse only if both versions still run.',
                    glossary: [
                        'Canary' => 'A release shown to a small share of traffic first.',
                        'Rollback' => 'Returning to the previous working version.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'environments-and-configuration',
                title: 'Environments & Configuration',
                lessonTitle: 'Environment Parity, Configuration, and Secrets',
                description: 'Keep environments similar while isolating data and credentials.',
                subject: 'DevOps',
                category: 'pipelines-releases',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Configuration is code\'s environment',
                introParagraph: 'The same artifact should run in every environment, with behaviour supplied by configuration. Secrets are a special category that must never be committed or baked into images.',
                imageSrc: '/images/lessons/devops-engineering/environments-configuration.svg',
                imageAlt: 'Diagram of environment parity, configuration, secret managers, and promotion',
                imageCaption: 'One artifact plus environment-specific configuration preserves parity.',
                sections: [
                    [
                        'heading' => 'Environment parity',
                        'body' => 'Development, staging, and production should share the same runtime, dependencies, and deployment mechanism, differing mainly in scale and data. Ephemeral preview environments per pull request shorten feedback. Avoid production-only snowflakes that behave differently from what was tested.',
                    ],
                    [
                        'heading' => 'Configuration and secrets',
                        'body' => 'Externalise configuration through environment variables or a configuration service. Keep non-sensitive defaults in code and environment-specific values outside it. Store secrets in a managed vault, inject them at runtime, scope access per service, and rotate them. Never log secret values or include them in build layers.',
                    ],
                    [
                        'heading' => 'Promotion and approvals',
                        'body' => 'Promote immutable artifacts through environments with automated checks and, where required, human approval. Separate duties so the person who writes code is not the only approver for production. Record approvals and environment changes for audit.',
                    ],
                ],
                callout: 'Config belongs in the environment; secrets belong in a vault.',
                objectives: ['Preserve parity while isolating environment data', 'Externalise configuration and secure secrets', 'Design artifact promotion and approval controls'],
                takeaways: ['One artifact plus configuration beats per-environment builds.', 'Secrets require vaulting, scoping, rotation, and redaction.', 'Approvals are controls only when they are enforced and recorded.'],
                basicPairs: [
                    ['Where should application secrets live?', 'In a managed secret store, injected at runtime with scoped access and audit logging.'],
                    ['What is environment parity?', 'Keeping runtimes, dependencies, and deployment mechanisms consistent across environments.'],
                    ['Why avoid baking secrets into images?', 'Image layers are stored and distributed, so secrets can be extracted even if later removed from the Dockerfile.'],
                    ['What is an ephemeral preview environment?', 'A temporary environment created per change, often per pull request, for realistic review and testing.'],
                ],
                mcq: [
                    'front' => 'Where should application secrets be stored?',
                    'correct' => 'A managed secret store injected at runtime',
                    'distractors' => ['In the Git repository', 'Baked into the container image'],
                    'explanation' => 'Secret managers scope access, support rotation, and keep secrets out of source and images.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the differences between environments', '3 environments with 20 settings each → 60 places to drift', 'One declared source → 20 settings in one place'],
                    steps: [
                        'List every setting each environment needs.',
                        'Keep the defaults in code and the rest as config.',
                        'Store secrets in a secret manager.',
                        'Compare the deployed settings across environments.',
                    ],
                    pair: [
                        'avoid' => 'A secret pasted into a container environment file in Git.',
                        'prefer' => 'A secret read at runtime from a secret manager.',
                    ],
                    tip: 'An environment that differs in one setting can fail in a way staging never shows.',
                    glossary: [
                        'Parity' => 'Keeping environments close enough that a test result transfers.',
                        'Secret manager' => 'A service that stores and restricts access to secrets.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'observability-and-slo',
                title: 'Observability & SLOs',
                lessonTitle: 'Observability, SLOs, and Release Verification',
                description: 'Use telemetry to decide whether a release is safe.',
                subject: 'DevOps',
                category: 'devops-reliability',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'You cannot automate what you cannot observe',
                introParagraph: 'Progressive delivery depends on trustworthy telemetry. Metrics, logs, and traces reveal whether a canary is healthy and whether users are actually being served.',
                imageSrc: '/images/lessons/devops-engineering/observability-slo.svg',
                imageAlt: 'Diagram of metrics, logs, traces, SLOs, and automated release gates',
                imageCaption: 'SLOs turn raw telemetry into a decision about whether to continue a release.',
                sections: [
                    [
                        'heading' => 'Telemetry and context',
                        'body' => 'Use OpenTelemetry or equivalent standards to emit metrics, logs, and traces with consistent service and request identifiers. Instrument at boundaries: ingress, dependencies, and queues. Avoid high-cardinality labels that explode storage cost, and sample traces deliberately while preserving errors.',
                    ],
                    [
                        'heading' => 'SLIs, SLOs, and error budgets',
                        'body' => 'A service level indicator is a measured ratio, such as successful requests or latency under a threshold. An SLO sets the target, and the error budget is the tolerated shortfall. Release gates can compare canary error-budget burn against the baseline before expanding traffic.',
                    ],
                    [
                        'heading' => 'Release verification',
                        'body' => 'Compare the canary with the baseline on the same metrics and time window. Synthetic checks prove key journeys from outside. Dashboards should link to runbooks and show deploy markers so a regression is visible in context. Alert on user-impacting symptoms with clear ownership.',
                    ],
                ],
                callout: 'If you cannot observe a release, you cannot safely automate it.',
                objectives: ['Instrument services with correlated telemetry', 'Define SLIs, SLOs, and error budgets', 'Automate release verification against a baseline'],
                takeaways: ['Correlation context is what makes telemetry useful.', 'Error budgets turn reliability into a release decision.', 'Deploy markers make regressions visible in context.'],
                basicPairs: [
                    ['What is an SLI?', 'A measured indicator of service behaviour, such as request success rate or latency.'],
                    ['What is an error budget?', 'The allowed amount of unreliability derived from an SLO target.'],
                    ['Why compare canary metrics with a baseline?', 'The baseline controls for traffic and time effects, isolating the change\'s impact.'],
                    ['What is a deploy marker?', 'An annotation on dashboards or telemetry showing when a release occurred.'],
                ],
                mcq: [
                    'front' => 'What is an SLI?',
                    'correct' => 'A measured indicator of service behaviour',
                    'distractors' => ['A deployment strategy', 'A type of secret stored in the configuration vault'],
                    'explanation' => 'SLIs are measurements; SLOs are targets applied to those measurements.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the error budget before you ship fast', '99.9% availability → about 43 minutes of downtime a month', '99.99% → about 4 minutes'],
                    steps: [
                        'Pick one service level for each user journey.',
                        'Measure it from real requests.',
                        'Alert when the budget burns too fast.',
                        'Pause releases when the budget is gone.',
                    ],
                    pair: [
                        'avoid' => 'A target written down with no measurement behind it.',
                        'prefer' => 'A target measured from real request data.',
                    ],
                    tip: 'An SLO is a target; an SLI is the number you measure against it.',
                    glossary: [
                        'SLO' => 'The target level of service for one measured signal.',
                        'Error budget' => 'The amount of failure the target allows.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'devsecops-and-supply-chain',
                title: 'DevSecOps & Supply Chain',
                lessonTitle: 'DevSecOps: Shift Left Without Shifting Blame',
                description: 'Embed security checks that are fast, specific, and owned.',
                subject: 'DevOps',
                category: 'devops-reliability',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Security is a delivery property',
                introParagraph: 'Security checks work when they run automatically, produce actionable findings, and have clear owners. Bolting on a scanner at the end creates a backlog, not assurance.',
                imageSrc: '/images/lessons/devops-engineering/devsecops-supply-chain.svg',
                imageAlt: 'Diagram of threat modeling, SAST, dependency scanning, and admission control',
                imageCaption: 'Layer preventive, detective, and blocking controls across the pipeline.',
                sections: [
                    [
                        'heading' => 'Threat modeling and secure design',
                        'body' => 'Identify assets, trust boundaries, and likely threats before implementation. Ask what happens if a credential leaks, an input is hostile, or a dependency is compromised. Design controls such as least privilege and encryption into the architecture rather than relying on scanners to catch design flaws.',
                    ],
                    [
                        'heading' => 'Pipeline security checks',
                        'body' => 'Static analysis finds insecure code patterns, dependency scanning finds vulnerable packages, secret scanning catches committed credentials, and IaC scanning catches unsafe cloud configuration. Container image scanning finds OS and library CVEs. Tune rules to reduce false positives and fail builds only on actionable thresholds.',
                    ],
                    [
                        'heading' => 'Supply chain and exceptions',
                        'body' => 'Verify artifact signatures and provenance at admission. Restrict who can publish packages and images. Maintain an exception process with a named owner, justification, and expiry for findings that cannot be fixed immediately. Review exceptions regularly rather than letting them become permanent.',
                    ],
                ],
                callout: 'Security gates must be fast, specific, and owned.',
                objectives: ['Threat-model a service and its trust boundaries', 'Place SAST, dependency, secret, and image scanning', 'Manage supply-chain verification and risk exceptions'],
                takeaways: ['Design controls prevent flaws scanners cannot see.', 'Actionable findings need owners and thresholds.', 'Exceptions must expire and be reviewed.'],
                basicPairs: [
                    ['Which scan finds vulnerable third-party dependencies?', 'Software composition analysis, or dependency scanning.'],
                    ['What does secret scanning catch?', 'Credentials accidentally committed to source or build artifacts.'],
                    ['Why verify signatures at admission?', 'It blocks unsigned or tampered artifacts from running in the cluster.'],
                    ['What makes a security exception acceptable?', 'A named owner, documented justification, compensating control, and an expiry date.'],
                ],
                mcq: [
                    'front' => 'Which scan detects vulnerable third-party dependencies?',
                    'correct' => 'Software composition analysis',
                    'distractors' => ['Static analysis of first-party code only', 'Infrastructure drift detection'],
                    'explanation' => 'SCA inspects dependency versions against vulnerability databases.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the dependencies before you scan', '1 service with 200 dependencies → 200 versions to check', 'A scan on every build finds new issues early'],
                    steps: [
                        'Scan the code, the dependencies, and the image.',
                        'Fail the build on a critical finding.',
                        'Sign the artifact and verify it at deploy.',
                        'Keep the scanner data current.',
                    ],
                    pair: [
                        'avoid' => 'A scan that runs monthly on the production image only.',
                        'prefer' => 'A scan on every build that blocks a critical finding.',
                    ],
                    tip: 'A scanner with a stale database reports old news.',
                    glossary: [
                        'SCA' => 'A scan that checks dependency versions for known flaws.',
                        'Provenance' => 'The record of what built an artifact and from which source.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'platform-engineering-and-incidents',
                title: 'Platform Engineering & Incidents',
                lessonTitle: 'Platform Engineering, Toil, and Incident Response',
                description: 'Give teams a paved road and a reliable way through failure.',
                subject: 'DevOps',
                category: 'devops-foundations',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'A platform is a product',
                introParagraph: 'Platform engineering reduces cognitive load by offering self-service capabilities with sane defaults. Its users are developers, so adoption and usability matter as much as technical correctness.',
                imageSrc: '/images/lessons/devops-engineering/platform-incidents.svg',
                imageAlt: 'Diagram of an internal developer platform, golden paths, and incident response',
                imageCaption: 'Golden paths and clear incident roles reduce both toil and recovery time.',
                sections: [
                    [
                        'heading' => 'Internal developer platform',
                        'body' => 'A platform bundles infrastructure, deployment, observability, and security into self-service workflows. Golden paths are supported defaults, not mandates; teams can deviate with ownership. Measure adoption, lead time, and support burden to decide what to build next.',
                    ],
                    [
                        'heading' => 'Reducing toil',
                        'body' => 'Toil is repetitive, manual, automatable work that scales with the service. Track it and automate the highest-frequency tasks first. Runbooks should become scripts, and recurring incidents should produce preventive work. Platform reliability itself needs SLOs and an on-call owner.',
                    ],
                    [
                        'heading' => 'Incident response and learning',
                        'body' => 'During an incident, assign an incident commander, communications lead, and operations lead. Stabilise first, then investigate. Keep a timeline and decisions. Afterward, hold a blameless postmortem with tracked actions and owners. Share findings so the whole organisation learns.',
                    ],
                ],
                callout: 'A platform is a product whose users are engineers.',
                objectives: ['Design golden paths and self-service platform capabilities', 'Identify and automate high-impact toil', 'Run structured incident response and postmortems'],
                takeaways: ['Adoption is the platform\'s success metric.', 'Automate toil before it grows with scale.', 'Incident roles and follow-through matter more than heroics.'],
                basicPairs: [
                    ['What is a golden path?', 'A supported, opinionated route for common engineering tasks that is easy to adopt and maintain.'],
                    ['What is toil?', 'Manual, repetitive, automatable work that provides little enduring value and scales with the service.'],
                    ['Who leads coordination during an incident?', 'The incident commander, supported by communications and operations roles.'],
                    ['What makes a postmortem actionable?', 'Specific corrective actions with owners, deadlines, and follow-up tracking.'],
                ],
                mcq: [
                    'front' => 'What is a golden path on an internal platform?',
                    'correct' => 'A supported default workflow for common engineering tasks',
                    'distractors' => ['A mandatory process with no exceptions', 'A production database backup'],
                    'explanation' => 'Golden paths make the right thing easy while allowing documented deviation.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the repeated tasks before you automate', 'A 20-minute task twice a day → 3.3 hours a week', 'One golden path → minutes per task'],
                    steps: [
                        'List the tasks people repeat every week.',
                        'Automate the most frequent one first.',
                        'Offer it as a self-service path.',
                        'Measure the time it gives back.',
                    ],
                    pair: [
                        'avoid' => 'A platform built before anyone asked for it.',
                        'prefer' => 'A golden path built from the most repeated request.',
                    ],
                    tip: 'Toil grows quietly; measure it before it fills the week.',
                    glossary: [
                        'Toil' => 'Manual, repeated work that adds no lasting value.',
                        'Golden path' => 'A supported default way to build and ship a service.',
                    ],
                ),
            ),
        ];
    }
}
