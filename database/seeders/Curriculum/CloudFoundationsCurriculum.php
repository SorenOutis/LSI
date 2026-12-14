<?php

namespace Database\Seeders\Curriculum;

class CloudFoundationsCurriculum extends CourseCurriculum
{
    public function course(): array
    {
        return [
            'name' => 'Cloud Computing Foundations',
            'description' => 'Understand cloud models and build on AWS, Azure, and GCP: compute, storage, networking, identity, resilience, cost, and governance.',
            'module_title' => 'Cloud Foundations',
            'module_description' => 'Twelve lessons covering service models, compute, storage, virtual networking, IAM, elasticity, infrastructure as code, observability, DR, cost, migration, and governance.',
            'learner_badge_name' => 'Cloud Foundations Associate',
            'learner_badge_description' => 'Completed all 12 lessons in Cloud Computing Foundations.',
        ];
    }

    public function categories(): array
    {
        return [
            [
                'name' => 'Cloud Models',
                'slug' => 'cloud-models',
                'description' => 'Service models, deployment choices, migration, and architecture.',
                'sort_order' => 1,
            ],
            [
                'name' => 'Core Services',
                'slug' => 'cloud-services',
                'description' => 'Compute, storage, databases, and elasticity.',
                'sort_order' => 2,
            ],
            [
                'name' => 'Networking & Security',
                'slug' => 'cloud-security',
                'description' => 'Virtual networks, connectivity, identity, and governance.',
                'sort_order' => 3,
            ],
            [
                'name' => 'Operations & Cost',
                'slug' => 'cloud-operations',
                'description' => 'Infrastructure as code, observability, resilience, and cost.',
                'sort_order' => 4,
            ],
        ];
    }

    public function topics(): array
    {
        return [
            $this->topic(
                slug: 'cloud-models-and-shared-responsibility',
                title: 'Cloud Models & Responsibility',
                lessonTitle: 'Cloud Service Models and Shared Responsibility',
                description: 'Choose service and deployment models with a clear security boundary.',
                subject: 'Cloud',
                category: 'cloud-models',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Cloud is a responsibility boundary',
                introParagraph: 'IaaS, PaaS, and SaaS move different amounts of operational work to the provider. The model you choose determines what you must secure, patch, and operate.',
                imageSrc: '/images/lessons/cloud-foundations/cloud-models.svg',
                imageAlt: 'Diagram comparing IaaS, PaaS, SaaS, deployment models, and shared responsibility',
                imageCaption: 'The provider always secures the physical cloud; the customer always owns data and access.',
                sections: [
                    [
                        'heading' => 'Service models and control',
                        'body' => 'With infrastructure as a service you manage the operating system and runtime. Platform as a service manages the runtime and leaves you with application configuration and data. Software as a service leaves configuration, identity, and data governance. More managed service means less operational control and more provider dependency.',
                    ],
                    [
                        'heading' => 'Deployment models',
                        'body' => 'Public cloud shares provider infrastructure across customers with logical isolation. Private cloud is dedicated to one organisation, whether on-premises or hosted. Hybrid connects both, while multi-cloud uses more than one provider. Each adds different identity, networking, and operational complexity.',
                    ],
                    [
                        'heading' => 'Shared responsibility',
                        'body' => 'The provider secures facilities, hardware, and the managed platform. The customer remains responsible for data classification, identity and access, configuration, and how workloads use the service. The split shifts by service: on virtual machines you patch the guest OS; on serverless you still control code, permissions, and data.',
                    ],
                ],
                callout: 'The provider secures the cloud; you secure what you put in it.',
                objectives: ['Compare IaaS, PaaS, and SaaS control boundaries', 'Explain deployment models and their trade-offs', 'Apply the shared responsibility model to a workload'],
                takeaways: ['Managed services reduce operations but not accountability.', 'Deployment model affects latency, cost, and complexity.', 'Data, identity, and configuration remain customer responsibilities.'],
                basicPairs: [
                    ['Under shared responsibility, who protects customer data?', 'The customer, including classification, access control, and encryption choices.'],
                    ['What does PaaS manage for you?', 'The underlying runtime, operating system, and much of the platform, leaving application code and configuration to you.'],
                    ['What is a multi-cloud strategy?', 'Using services from more than one cloud provider, usually to avoid lock-in or meet regional requirements.'],
                    ['What changes when moving from IaaS to serverless?', 'You stop managing servers but remain responsible for code, identity, configuration, and data.'],
                ],
                mcq: [
                    'front' => 'Under the shared responsibility model, who owns customer data protection?',
                    'correct' => 'The customer',
                    'distractors' => ['The cloud provider alone', 'Neither party'],
                    'explanation' => 'Providers secure infrastructure; customers remain accountable for their data and access choices.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the layers before you pick a model', 'One virtual machine → you patch the OS and the app', 'One managed service → the provider patches the OS'],
                    steps: [
                        'List the services you need and who runs each.',
                        'Choose IaaS, PaaS, or SaaS per workload.',
                        'Write who patches, secures, and backs up each layer.',
                        'Check the contract for the parts you keep.',
                    ],
                    pair: [
                        'avoid' => 'A shared responsibility list kept only in a slide.',
                        'prefer' => 'A written responsibility table per service.',
                    ],
                    tip: 'The provider secures the cloud; you still secure what you put in it.',
                    glossary: [
                        'Shared responsibility' => 'The split of security duties between provider and customer.',
                        'IaaS' => 'Raw compute, storage, and network that you manage.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'compute-and-containers',
                title: 'Compute & Containers',
                lessonTitle: 'Virtual Machines, Containers, and Serverless Compute',
                description: 'Match the compute model to the workload and its operational budget.',
                subject: 'Cloud',
                category: 'cloud-services',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Compute is a spectrum of control',
                introParagraph: 'Virtual machines offer full control, containers package an application with its runtime, and functions remove server management entirely. The right choice depends on state, traffic shape, and team capacity.',
                imageSrc: '/images/lessons/cloud-foundations/compute-containers.svg',
                imageAlt: 'Diagram comparing virtual machines, containers, and serverless functions',
                imageCaption: 'Smaller compute units reduce operations but constrain runtime and state.',
                sections: [
                    [
                        'heading' => 'Virtual machines and instance families',
                        'body' => 'A VM provides a full guest operating system on virtualised hardware. Instance families optimise for general purpose, compute, memory, or storage. Choose an image, size, and network placement, then automate patching and replacement. Reserved capacity and spot instances change the cost profile but not the operational responsibility.',
                    ],
                    [
                        'heading' => 'Containers and orchestration',
                        'body' => 'A container packages an application with its dependencies and shares the host kernel. Managed container services run images without managing hosts, while Kubernetes adds scheduling, scaling, and service discovery at the cost of complexity. Pin image digests, scan images, and keep persistent state outside the container.',
                    ],
                    [
                        'heading' => 'Serverless functions',
                        'body' => 'Functions run in response to events and scale automatically, including to zero. Cold starts, execution time limits, and statelessness shape their design. They fit event processing, scheduled tasks, and APIs with bursty traffic, but long-running or latency-sensitive workloads may need containers or VMs instead.',
                    ],
                ],
                callout: 'Pick the smallest unit of compute that meets the workload.',
                objectives: ['Compare virtual machines, containers, and functions', 'Size and scale compute for a workload', 'Identify when serverless is a poor fit'],
                takeaways: ['Containers share a kernel and package user-space dependencies.', 'Managed orchestration reduces host work but not application design.', 'Serverless trades control for elasticity and operational simplicity.'],
                basicPairs: [
                    ['Which compute model bills per request and can scale to zero?', 'Serverless functions.'],
                    ['What does a container share with its host?', 'The operating system kernel; it packages the application and user-space dependencies.'],
                    ['When is serverless a poor fit?', 'For long-running, stateful, or latency-sensitive workloads with strict cold-start requirements.'],
                    ['Why keep state outside containers?', 'Containers are ephemeral and may be replaced at any time, so local state is lost.'],
                ],
                mcq: [
                    'front' => 'Which compute model can scale to zero and bills per invocation?',
                    'correct' => 'Serverless functions',
                    'distractors' => ['Dedicated virtual machines', 'Bare-metal servers'],
                    'explanation' => 'Functions are event-driven and consume resources only while executing.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the idle cost before you choose', 'One always-on server → 730 billed hours a month', 'One serverless function → billed per request and run time'],
                    steps: [
                        'Describe the traffic shape of the workload.',
                        'Choose a server, a container, or a function.',
                        'Set the scaling limits before you deploy.',
                        'Measure the idle time in the first week.',
                    ],
                    pair: [
                        'avoid' => 'A server sized for the yearly peak and idle all year.',
                        'prefer' => 'A small baseline that scales with the load.',
                    ],
                    tip: 'A serverless function that runs all day costs more than a small server.',
                    glossary: [
                        'Serverless' => 'Running code on demand without managing a server.',
                        'Autoscaling' => 'Adding or removing capacity as the load changes.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'storage-and-databases',
                title: 'Storage & Managed Databases',
                lessonTitle: 'Object, Block, and File Storage with Managed Databases',
                description: 'Choose storage and database services by access pattern and durability.',
                subject: 'Cloud',
                category: 'cloud-services',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Storage is not one product',
                introParagraph: 'Object storage serves files over an API, block storage attaches to a compute instance, and file storage provides a shared filesystem. Databases add consistency, query, and recovery guarantees on top.',
                imageSrc: '/images/lessons/cloud-foundations/storage-databases.svg',
                imageAlt: 'Diagram comparing object, block, and file storage with managed database replicas',
                imageCaption: 'Access pattern, consistency, and recovery requirements drive storage choice.',
                sections: [
                    [
                        'heading' => 'Object, block, and file storage',
                        'body' => 'Object storage is durable, scalable, and accessed by key over HTTP; it suits static assets, backups, and data lakes. Block storage behaves like a disk attached to one instance and suits databases and operating systems. File storage offers shared POSIX semantics for lift-and-shift and shared application data.',
                    ],
                    [
                        'heading' => 'Managed databases',
                        'body' => 'Managed relational and NoSQL services handle provisioning, patching, backups, and replication. Choose by consistency, query model, scale, and operational fit. Understand connection limits and pooling. Multi-AZ replicas improve availability; read replicas improve read scale but can lag behind the primary.',
                    ],
                    [
                        'heading' => 'Lifecycle and recovery',
                        'body' => 'Enable encryption at rest and in transit, versioning, and lifecycle rules that move cold data to cheaper tiers. Point-in-time recovery and tested restores protect against deletion and corruption. Replication is not a backup: a bad write propagates to replicas, so retain independent recovery points.',
                    ],
                ],
                callout: 'Durability is not backup; replication is not recovery.',
                objectives: ['Select object, block, or file storage appropriately', 'Compare managed database options and trade-offs', 'Design lifecycle, encryption, and recovery policies'],
                takeaways: ['Object storage is API-based; block storage is instance-attached.', 'Managed databases shift operational work, not schema design.', 'Independent backups are required even with replication.'],
                basicPairs: [
                    ['Which storage is best for static website assets?', 'Object storage, because it scales, serves over HTTP, and supports lifecycle policies.'],
                    ['What is the difference between a read replica and a backup?', 'A replica is a live copy for read scaling; a backup is an independent recovery point that survives logical corruption.'],
                    ['Why enable object versioning?', 'It preserves prior versions after overwrite or deletion and supports recovery from mistakes.'],
                    ['What does block storage attach to?', 'A compute instance as a virtual disk, typically for filesystems and databases.'],
                ],
                mcq: [
                    'front' => 'Which storage type is best for static website assets?',
                    'correct' => 'Object storage',
                    'distractors' => ['Block storage', 'A local instance disk'],
                    'explanation' => 'Object storage is durable, HTTP-accessible, and scales without attaching disks.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the stored volume before you choose', '1 TB in object storage → cheap per GB and durable', '1 TB on a block disk → attached to one host'],
                    steps: [
                        'Classify the data as files, disks, or rows.',
                        'Choose object, block, or a managed database.',
                        'Set the backup and retention policy.',
                        'Check the access pattern against the price.',
                    ],
                    pair: [
                        'avoid' => 'A database on one unmanaged disk with no backup.',
                        'prefer' => 'A managed database with automated backups.',
                    ],
                    tip: 'Object storage is for files, not for a live database file.',
                    glossary: [
                        'Object storage' => 'Files stored by key over HTTP, without a mounted disk.',
                        'Block storage' => 'A disk attached to one host and formatted with a filesystem.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'virtual-networking',
                title: 'Virtual Networking & Connectivity',
                lessonTitle: 'Virtual Networks, Subnets, and Secure Connectivity',
                description: 'Design cloud networks with explicit routes and private boundaries.',
                subject: 'Cloud',
                category: 'cloud-security',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'The network defines reachability',
                introParagraph: 'A virtual private cloud is an isolated address space. Subnets, route tables, gateways, and security controls decide which resources can talk to each other and to the internet.',
                imageSrc: '/images/lessons/cloud-foundations/virtual-networking.svg',
                imageAlt: 'Diagram of a VPC with public and private subnets, NAT, and security groups',
                imageCaption: 'Public and private subnets differ by routing, not by a single toggle.',
                sections: [
                    [
                        'heading' => 'VPCs, subnets, and routing',
                        'body' => 'A VPC or VNet is a CIDR block divided into subnets across availability zones. A public subnet routes to an internet gateway; a private subnet reaches the internet through a NAT gateway for outbound traffic. Route tables are the source of truth for reachability, and overlapping CIDRs make peering impossible.',
                    ],
                    [
                        'heading' => 'Security groups and network ACLs',
                        'body' => 'Security groups are stateful, instance-level allowlists. Network ACLs are stateless, subnet-level rules evaluated in order. Default-deny, reference security groups rather than broad CIDRs, and restrict management ports to known networks. Private endpoints keep service traffic off the public internet.',
                    ],
                    [
                        'heading' => 'Hybrid and multi-VPC connectivity',
                        'body' => 'VPNs provide encrypted connectivity over the internet, while dedicated interconnects offer predictable bandwidth. VPC peering connects networks directly but does not transit. A transit gateway or hub-and-spoke design centralises routing. Private DNS must resolve consistently across connected networks.',
                    ],
                ],
                callout: 'A public subnet is a routing decision, not a checkbox.',
                objectives: ['Design VPC CIDRs and public/private subnets', 'Apply security groups and network ACLs correctly', 'Choose connectivity for hybrid and multi-VPC designs'],
                takeaways: ['Route tables determine whether a subnet is public.', 'Security groups are stateful; network ACLs are stateless.', 'Overlapping address ranges block direct peering.'],
                basicPairs: [
                    ['What connects a private subnet to the internet for outbound traffic?', 'A NAT gateway with a route in the private subnet\'s route table.'],
                    ['What is the difference between a security group and a network ACL?', 'Security groups are stateful and attach to resources; network ACLs are stateless and apply at the subnet boundary.'],
                    ['Why avoid overlapping VPC CIDRs?', 'Overlapping ranges cannot be peered or routed directly without translation.'],
                    ['What does a private endpoint do?', 'Provides private connectivity to a service without traversing the public internet.'],
                ],
                mcq: [
                    'front' => 'What connects a private subnet to the internet for outbound-only traffic?',
                    'correct' => 'A NAT gateway',
                    'distractors' => ['An internet gateway attached directly', 'A security group'],
                    'explanation' => 'A NAT gateway allows outbound access while preventing inbound connections.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the subnets before you design', '1 network with 3 subnets → public, private app, private data', 'Each subnet needs its own range and route table'],
                    steps: [
                        'Write the address range for the whole network.',
                        'Split the range into public and private subnets.',
                        'Route outbound traffic through one gateway.',
                        'Open only the ports each tier needs.',
                    ],
                    pair: [
                        'avoid' => 'A database subnet with a route to the internet.',
                        'prefer' => 'A private subnet with no inbound route.',
                    ],
                    tip: 'A route table decides reachability; a security group decides the port.',
                    glossary: [
                        'VPC' => 'A private network range that you define in the cloud.',
                        'NAT gateway' => 'A service that lets private hosts reach out with no inbound access.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'identity-and-access',
                title: 'Cloud Identity & Access',
                lessonTitle: 'Cloud IAM, Federation, and Least Privilege',
                description: 'Make identity the control plane for every cloud action.',
                subject: 'Cloud',
                category: 'cloud-security',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Every API call has an identity',
                introParagraph: 'Cloud permissions are granted through policies attached to users, groups, roles, or resources. Long-lived access keys are the most common credential failure; federation and workload identity remove them.',
                imageSrc: '/images/lessons/cloud-foundations/identity-access.svg',
                imageAlt: 'Diagram of IAM principals, policies, roles, federation, and least privilege',
                imageCaption: 'Roles and federation issue short-lived credentials instead of permanent keys.',
                sections: [
                    [
                        'heading' => 'Principals, policies, and roles',
                        'body' => 'A principal is a user, group, role, or service. Policies grant actions on resources, optionally with conditions. Roles are assumable identities that issue temporary credentials; they can be attached to workloads, users, or federated identities. Prefer roles over embedding static keys in applications.',
                    ],
                    [
                        'heading' => 'Least privilege and boundaries',
                        'body' => 'Grant the minimum actions on specific resources, and use conditions such as source network or MFA where supported. Permission boundaries and service control policies cap maximum permissions. Access analyzers identify external or unused access. Review wildcards and privilege escalation paths before deployment.',
                    ],
                    [
                        'heading' => 'Federation and workload identity',
                        'body' => 'OIDC or SAML federation lets an external identity provider issue cloud access without separate passwords. Workload identity lets a VM, container, or CI job assume a role through a trusted token. Secrets managers hold application secrets, but eliminating long-lived credentials is better than rotating them.',
                    ],
                ],
                callout: 'A role is a credential with a purpose; a static key is a liability.',
                objectives: ['Explain IAM principals, policies, and role assumption', 'Apply least privilege and permission boundaries', 'Use federation and workload identity instead of static keys'],
                takeaways: ['Roles issue temporary credentials and reduce key sprawl.', 'Wildcard permissions create hidden privilege escalation paths.', 'Federation removes passwords without removing accountability.'],
                basicPairs: [
                    ['What is the best way for a VM to access cloud storage?', 'Attach a role to the VM and grant the role only the required storage actions.'],
                    ['What does a permission boundary do?', 'Caps the maximum permissions an identity can receive, even if its policies allow more.'],
                    ['Why are long-lived access keys risky?', 'They are easy to leak, hard to attribute, and remain valid until rotated or revoked.'],
                    ['What is OIDC federation?', 'Trusting an external identity provider\'s signed token to grant short-lived cloud credentials.'],
                ],
                mcq: [
                    'front' => 'What is the best way for a virtual machine to access cloud storage?',
                    'correct' => 'Attach an IAM role with scoped permissions',
                    'distractors' => ['Store a permanent access key in the image', 'Use the root account'],
                    'explanation' => 'Roles provide temporary, scoped credentials without embedding secrets.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the roles before you grant', '200 users with admin roles → 200 ways to change everything', '3 reviewed roles → 3 clear boundaries'],
                    steps: [
                        'Start each role with no permissions.',
                        'Add only what the job needs.',
                        'Use temporary credentials, not stored keys.',
                        'Review the role assignment each quarter.',
                    ],
                    pair: [
                        'avoid' => 'A long-lived access key stored in a config file.',
                        'prefer' => 'A role that issues temporary credentials.',
                    ],
                    tip: 'A role that assumes another role can be traced; a shared key cannot.',
                    glossary: [
                        'Role' => 'A set of permissions that a trusted identity can assume.',
                        'Federation' => 'Trusting another identity provider to sign users in.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'elasticity-and-load-balancing',
                title: 'Elasticity & Load Balancing',
                lessonTitle: 'Load Balancing, Autoscaling, and Elastic Design',
                description: 'Scale capacity with traffic while keeping failures contained.',
                subject: 'Cloud',
                category: 'cloud-services',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Scale the fleet, not the pet',
                introParagraph: 'Elasticity works when instances are disposable and state lives elsewhere. A load balancer distributes traffic, health checks remove unhealthy targets, and autoscaling adjusts capacity from metrics.',
                imageSrc: '/images/lessons/cloud-foundations/elasticity-load-balancing.svg',
                imageAlt: 'Diagram of a load balancer, health checks, and an autoscaling group',
                imageCaption: 'Health checks and stateless instances make rolling replacement safe.',
                sections: [
                    [
                        'heading' => 'Load balancers and health checks',
                        'body' => 'Layer 4 load balancers route TCP or UDP by address and port; layer 7 load balancers inspect HTTP and can route by path or host. Health checks must test real dependency health, not just an open port. Draining connections before removing a target prevents dropped requests.',
                    ],
                    [
                        'heading' => 'Autoscaling',
                        'body' => 'Target tracking adjusts capacity to keep a metric near a target, such as average CPU or requests per target. Step scaling reacts to thresholds. Cooldowns and warm-up prevent flapping. Scale on a signal that reflects demand and test scale-in as carefully as scale-out.',
                    ],
                    [
                        'heading' => 'Elastic application design',
                        'body' => 'Instances should be stateless and replaceable, with sessions and uploads stored externally. Use retries with backoff, timeouts, and circuit breakers to stop cascading failures. Distribute across availability zones, and verify that the database and downstream dependencies can handle the scaled load.',
                    ],
                ],
                callout: 'Autoscaling cannot fix state stored on a single instance.',
                objectives: ['Choose layer 4 or layer 7 load balancing', 'Configure health checks and autoscaling policies', 'Remove state and cascading failures from elastic workloads'],
                takeaways: ['Health checks should reflect application readiness.', 'Scaling is only useful if downstream capacity scales too.', 'Circuit breakers contain failure instead of amplifying it.'],
                basicPairs: [
                    ['Which load balancer can route by URL path?', 'A layer 7 application load balancer.'],
                    ['What is connection draining?', 'Allowing in-flight requests to finish before removing a target from service.'],
                    ['Why must instances be stateless for autoscaling?', 'New instances must serve any request, and terminated instances must not lose unique state.'],
                    ['What does a circuit breaker do?', 'Stops calls to a failing dependency for a period, allowing recovery and preventing cascading failure.'],
                ],
                mcq: [
                    'front' => 'Which load balancer can route requests by URL path?',
                    'correct' => 'A layer 7 application load balancer',
                    'distractors' => ['A layer 4 network load balancer', 'A NAT gateway'],
                    'explanation' => 'Layer 7 inspects HTTP and can route by host, path, or header.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the peak before you set a limit', '10x the daily load for 30 minutes → plan for that minute', 'A slow scale-out adds minutes to the recovery'],
                    steps: [
                        'Measure the daily and peak request rate.',
                        'Set the minimum and maximum instance count.',
                        'Add a load balancer health check.',
                        'Test one instance failure under load.',
                    ],
                    pair: [
                        'avoid' => 'A maximum instance count with no budget alert.',
                        'prefer' => 'A tested scaling limit with a cost alert.',
                    ],
                    tip: 'Scaling out helps only if the app keeps no session on one instance.',
                    glossary: [
                        'Load balancer' => 'A service that spreads requests across instances.',
                        'Health check' => 'A repeated test that removes an unhealthy instance.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'cloud-infrastructure-as-code',
                title: 'Infrastructure as Code',
                lessonTitle: 'Infrastructure as Code: Terraform, State, and Guardrails',
                description: 'Provision cloud infrastructure through reviewed, repeatable code.',
                subject: 'Cloud',
                category: 'cloud-operations',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'ClickOps does not survive a second environment',
                introParagraph: 'Infrastructure as code makes cloud resources declarative and reviewable. The plan is the change proposal; state is the record of what exists; modules are the reusable units.',
                imageSrc: '/images/lessons/cloud-foundations/infrastructure-as-code.svg',
                imageAlt: 'Diagram of declarative configuration, plan, apply, state, and policy checks',
                imageCaption: 'Plan, review, apply, and store state securely to keep infrastructure reproducible.',
                sections: [
                    [
                        'heading' => 'Declarative configuration and state',
                        'body' => 'Terraform, CloudFormation, and Bicep describe desired resources, and the tool calculates the difference from current state. State maps configuration to real resources and must be stored remotely with locking and encryption. Never commit state or secrets; treat state as sensitive operational data.',
                    ],
                    [
                        'heading' => 'Plan, review, and apply',
                        'body' => 'Run a plan before every apply and review replacements, deletions, and permission changes. Split environments into separate state and accounts. Use modules for reusable patterns, but avoid premature abstraction. Apply through automation with an auditable identity, not a developer\'s long-lived credentials.',
                    ],
                    [
                        'heading' => 'Drift and policy guardrails',
                        'body' => 'Manual changes cause drift between code and reality. Detect drift on a schedule and reconcile deliberately. Policy as code can block public buckets, unencrypted volumes, or overly broad roles before deployment. Version modules and pin provider versions so upgrades are intentional.',
                    ],
                ],
                callout: 'If it is not in code, it is not reproducible.',
                objectives: ['Explain declarative IaC, plan, and state', 'Review changes and separate environment state', 'Detect drift and enforce policy guardrails'],
                takeaways: ['State is sensitive and must be remote and locked.', 'Always review the plan before applying.', 'Policy as code catches unsafe defaults before deployment.'],
                basicPairs: [
                    ['What does terraform plan do?', 'Calculates proposed changes and shows them without applying them.'],
                    ['Why must remote state be locked?', 'Concurrent applies could corrupt state and create inconsistent infrastructure.'],
                    ['What is infrastructure drift?', 'A difference between the declared configuration and the actual deployed resources, usually caused by manual changes.'],
                    ['Why separate state per environment?', 'It limits blast radius and prevents one environment\'s changes from affecting another.'],
                ],
                mcq: [
                    'front' => 'What does terraform plan do?',
                    'correct' => 'Previews proposed changes without applying them',
                    'distractors' => ['Applies changes immediately', 'Deletes all managed resources'],
                    'explanation' => 'Plan computes a diff for review; apply executes it.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the resources before you import', '50 resources in one state file → 50 items per change', 'Smaller stacks → a smaller blast radius'],
                    steps: [
                        'Write the plan in code, not in the console.',
                        'Review the plan before every apply.',
                        'Keep the state in a locked remote backend.',
                        'Test the change in a non-production account.',
                    ],
                    pair: [
                        'avoid' => 'Resources changed by hand after the code was applied.',
                        'prefer' => 'Every change made through code and reviewed as a plan.',
                    ],
                    tip: 'A plan that shows no change is the best evidence the code is true.',
                    glossary: [
                        'State' => 'The record of what the code has already created.',
                        'Plan' => 'A preview of the changes before they are applied.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'monitoring-and-observability',
                title: 'Monitoring & Observability',
                lessonTitle: 'Metrics, Logs, Traces, and Actionable Alerts',
                description: 'Know whether the service is healthy before users tell you.',
                subject: 'Cloud',
                category: 'cloud-operations',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Observability is a design property',
                introParagraph: 'Metrics show trends, logs explain events, and traces follow a request across services. None is sufficient alone, and all depend on consistent context such as request and trace identifiers.',
                imageSrc: '/images/lessons/cloud-foundations/monitoring-observability.svg',
                imageAlt: 'Diagram of metrics, logs, traces, dashboards, and alerting',
                imageCaption: 'Correlate the three signals to move from symptom to cause.',
                sections: [
                    [
                        'heading' => 'Metrics, logs, and traces',
                        'body' => 'Metrics are cheap numeric time series for dashboards and alerts. Logs capture discrete events with context, and structured logs are queryable at scale. Traces follow a request across services and expose latency in each span. Correlate them with shared request IDs and consistent service names.',
                    ],
                    [
                        'heading' => 'Dashboards and alerts',
                        'body' => 'Track latency, traffic, errors, and saturation, plus business metrics that reflect user impact. Alert on symptoms and error-budget burn, not on every moving metric. Set thresholds with enough duration to avoid noise, and include a runbook link and owner in every alert.',
                    ],
                    [
                        'heading' => 'Service levels and cost',
                        'body' => 'An SLO is a target for a measurable service level, such as successful requests under 300 ms. The error budget is the allowed failure. Review SLOs with product owners. Retain high-cardinality data selectively because observability costs grow quickly with volume and retention.',
                    ],
                ],
                callout: 'Alert on symptoms users feel, not every metric that moves.',
                objectives: ['Use metrics, logs, and traces together', 'Design actionable alerts and dashboards', 'Define service levels and manage observability cost'],
                takeaways: ['Shared request context makes signals correlatable.', 'Alert fatigue is a reliability risk.', 'SLOs connect monitoring to user expectations.'],
                basicPairs: [
                    ['What are the four golden signals?', 'Latency, traffic, errors, and saturation.'],
                    ['Why alert on symptoms rather than causes?', 'Symptoms reflect user impact; cause-based alerts often produce noise without proving harm.'],
                    ['What is an error budget?', 'The allowed amount of unreliability derived from an SLO.'],
                    ['How do traces differ from logs?', 'Traces follow a request across services and show timing per span; logs record discrete events with context.'],
                ],
                mcq: [
                    'front' => 'Which signal follows a request across multiple services?',
                    'correct' => 'A distributed trace',
                    'distractors' => ['A single metric', 'A static dashboard'],
                    'explanation' => 'Traces stitch spans from different services into one request timeline.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the log volume before you collect everything', '1,000 requests a second → millions of log lines a day', 'A 10% sample keeps the trend and cuts the cost'],
                    steps: [
                        'List the signals that answer a real question.',
                        'Collect metrics first, then logs and traces.',
                        'Alert on the symptom the user feels.',
                        'Give every alert an owner and a runbook.',
                    ],
                    pair: [
                        'avoid' => 'An alert on every error line in the log.',
                        'prefer' => 'An alert on the error rate that breaks the service level.',
                    ],
                    tip: 'A trace shows where one request spent its time; a metric shows how often.',
                    glossary: [
                        'SLI' => 'A measured value, such as the share of successful requests.',
                        'Trace' => 'The recorded path of one request across services.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'resilience-and-disaster-recovery',
                title: 'Resilience & Disaster Recovery',
                lessonTitle: 'Failure Domains, RTO/RPO, and Disaster Recovery',
                description: 'Design for failure and prove recovery before you need it.',
                subject: 'Cloud',
                category: 'cloud-operations',
                estimatedMinutes: 36,
                lessonMinutes: 22,
                introHeading: 'Availability is a chain of failure domains',
                introParagraph: 'An availability zone can fail; a region can fail; a dependency can fail. Resilience means limiting the blast radius and knowing exactly how much data and time you can afford to lose.',
                imageSrc: '/images/lessons/cloud-foundations/resilience-dr.svg',
                imageAlt: 'Diagram of availability zones, regions, RTO/RPO, and recovery strategies',
                imageCaption: 'RTO bounds downtime; RPO bounds data loss; architecture must satisfy both.',
                sections: [
                    [
                        'heading' => 'RTO, RPO, and recovery strategies',
                        'body' => 'Recovery time objective is the maximum acceptable downtime; recovery point objective is the maximum acceptable data loss. Backup and restore is cheapest but slowest. Pilot light keeps minimal core capacity, warm standby keeps a scaled-down copy, and active-active runs full capacity in multiple regions.',
                    ],
                    [
                        'heading' => 'Failure domains and replication',
                        'body' => 'Deploy across availability zones to survive a data-centre failure. Multi-region protects against regional failure but introduces replication lag, data residency, and failover complexity. Asynchronous replication implies potential data loss; synchronous replication trades latency for consistency.',
                    ],
                    [
                        'heading' => 'Testing recovery',
                        'body' => 'A disaster recovery plan is unproven until restored. Run restore drills, failover game days, and dependency-loss exercises. Measure actual RTO and compare data loss with the RPO. Automate runbooks where possible and assign clear decision authority for declaring a disaster.',
                    ],
                ],
                callout: 'An untested DR plan is a hypothesis.',
                objectives: ['Define RTO and RPO for a workload', 'Compare backup, pilot light, warm standby, and active-active', 'Test recovery against measurable targets'],
                takeaways: ['Multi-AZ and multi-region solve different failure scopes.', 'Replication alone does not protect against logical corruption.', 'Recovery exercises turn assumptions into evidence.'],
                basicPairs: [
                    ['What does RPO measure?', 'The maximum acceptable amount of data loss, measured in time.'],
                    ['What is a pilot light strategy?', 'Keeping a minimal core environment running in the recovery region, ready to scale up during disaster.'],
                    ['Why can asynchronous replication cause data loss?', 'Recent writes may not have reached the replica before failover.'],
                    ['What should a restore drill measure?', 'Actual recovery time and recovered data point compared with RTO and RPO.'],
                ],
                mcq: [
                    'front' => 'What does RPO measure?',
                    'correct' => 'The maximum acceptable data loss',
                    'distractors' => ['The maximum acceptable downtime', 'The number of availability zones'],
                    'explanation' => 'Recovery point objective defines how much data loss is tolerable.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the recovery time before you promise it', 'A 4-hour restore target → tested restores on a schedule', 'A cross-region copy adds cost and cuts the loss'],
                    steps: [
                        'Write the recovery time and recovery point targets.',
                        'Copy the data to a second region.',
                        'Test a restore, not only a backup.',
                        'Record how long the test really took.',
                    ],
                    pair: [
                        'avoid' => 'A backup in one region with no restore test.',
                        'prefer' => 'A cross-region copy with a timed restore test.',
                    ],
                    tip: 'A recovery target is a promise; only a restore test proves it.',
                    glossary: [
                        'RTO' => 'The longest time a service may stay down.',
                        'RPO' => 'The most data the business can afford to lose.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'cost-management',
                title: 'Cloud Cost Management',
                lessonTitle: 'Cloud Cost Visibility, Optimization, and Commitment',
                description: 'Make cost a design metric without sacrificing reliability.',
                subject: 'Cloud',
                category: 'cloud-operations',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Cloud spend follows architecture',
                introParagraph: 'Cost is driven by resource size, data transfer, storage class, and idle capacity. You cannot optimize what you cannot attribute, so tagging and account structure come first.',
                imageSrc: '/images/lessons/cloud-foundations/cost-management.svg',
                imageAlt: 'Diagram of tagging, budgets, rightsizing, storage tiers, and commitments',
                imageCaption: 'Visibility, ownership, and lifecycle policies turn cost into an engineering metric.',
                sections: [
                    [
                        'heading' => 'Visibility and attribution',
                        'body' => 'Tag resources with owner, environment, cost centre, and application. Enforce required tags through policy. Use budgets and anomaly detection to catch unexpected spend early. Showback or chargeback makes teams accountable for the resources they own.',
                    ],
                    [
                        'heading' => 'Pricing and commitment',
                        'body' => 'On-demand pricing is flexible but expensive at steady state. Reserved instances and savings plans discount predictable usage in exchange for commitment. Spot capacity is cheap but interruptible, so it suits fault-tolerant batch work. Match the pricing model to the workload\'s risk tolerance.',
                    ],
                    [
                        'heading' => 'Optimization',
                        'body' => 'Rightsize instances using utilization data, delete unattached volumes and old snapshots, and move cold objects to cheaper tiers. Set lifecycle rules for logs and backups. Optimize data transfer by keeping chatty services in the same region. Review commitments before renewal to avoid locking in waste.',
                    ],
                ],
                callout: 'The most expensive resource is the one nobody owns.',
                objectives: ['Attribute cloud spend with tags and accounts', 'Choose pricing models for different workloads', 'Reduce waste through rightsizing and lifecycle policies'],
                takeaways: ['Tagging and ownership precede meaningful optimization.', 'Commitments reduce cost only when usage is predictable.', 'Data transfer and idle resources are common hidden costs.'],
                basicPairs: [
                    ['Which pricing model suits fault-tolerant batch work?', 'Spot or interruptible capacity, provided the workload can checkpoint and retry.'],
                    ['Why are tags essential for cost management?', 'They attribute spend to owners, environments, and applications so waste can be found and fixed.'],
                    ['What is rightsizing?', 'Matching resource size and type to actual workload demand based on utilization data.'],
                    ['How can storage costs grow silently?', 'Old snapshots, unattached volumes, and retained logs accumulate without lifecycle policies.'],
                ],
                mcq: [
                    'front' => 'Which pricing model best suits interruptible batch work?',
                    'correct' => 'Spot capacity',
                    'distractors' => ['Reserved instances for steady databases', 'On-demand dedicated hosts'],
                    'explanation' => 'Spot is discounted but can be reclaimed, so it fits fault-tolerant, checkpointed jobs.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the idle resources before you optimize', 'One unused instance → 730 billed hours a month', 'A reserved plan on steady load → a large discount'],
                    steps: [
                        'Tag every resource with an owner and a purpose.',
                        'Find idle and oversized resources.',
                        'Commit only the steady baseline.',
                        'Alert on a budget that is nearly spent.',
                    ],
                    pair: [
                        'avoid' => 'A commitment bought before the usage pattern is known.',
                        'prefer' => 'A commitment on the load that never drops.',
                    ],
                    tip: 'A resource with no owner tag is usually the one that costs the most.',
                    glossary: [
                        'Tag' => 'A key and value attached to a resource for tracking.',
                        'Commitment' => 'A promise to use a service for a period in exchange for a lower price.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'migration-and-well-architected',
                title: 'Migration & Well-Architected Design',
                lessonTitle: 'Cloud Migration and Well-Architected Foundations',
                description: 'Move workloads deliberately and design against a proven framework.',
                subject: 'Cloud',
                category: 'cloud-models',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Migration is a portfolio decision',
                introParagraph: 'Not every application should move the same way. The six Rs range from retirement to refactoring, and the right choice depends on business value, technical debt, and timing.',
                imageSrc: '/images/lessons/cloud-foundations/migration-well-architected.svg',
                imageAlt: 'Diagram of migration strategies, landing zone, and well-architected pillars',
                imageCaption: 'A landing zone and migration waves reduce risk before workloads move.',
                sections: [
                    [
                        'heading' => 'Migration strategies',
                        'body' => 'Retire applications that no longer earn their keep, retain what is not ready, rehost with minimal change, replatform with managed services, refactor for cloud-native design, and repurchase with SaaS. Rehosting is fast but preserves existing problems; refactoring is expensive but can unlock elasticity and reduce operations.',
                    ],
                    [
                        'heading' => 'Landing zones and waves',
                        'body' => 'A landing zone provides accounts, identity, networking, logging, and guardrails before workloads arrive. Group applications into waves by dependency and risk. Discover dependencies, define cutover and rollback, and validate performance and security in the target environment.',
                    ],
                    [
                        'heading' => 'The Well-Architected pillars',
                        'body' => 'Operational excellence, security, reliability, performance efficiency, cost optimization, and sustainability provide a review lens. Trade-offs are explicit: stronger resilience costs more, and lower latency may require regional duplication. Review workloads regularly rather than treating architecture as a one-time event.',
                    ],
                ],
                callout: 'Lift-and-shift is a starting point, not a target architecture.',
                objectives: ['Select a migration strategy for a workload', 'Plan a landing zone and migration waves', 'Review designs against the Well-Architected pillars'],
                takeaways: ['Portfolio decisions beat per-server decisions.', 'A landing zone reduces repeated security and network work.', 'Architecture trade-offs should be documented, not implicit.'],
                basicPairs: [
                    ['What is a landing zone?', 'A preconfigured, governed cloud foundation with accounts, identity, networking, logging, and policy guardrails.'],
                    ['What is the difference between rehost and replatform?', 'Rehost moves an application with minimal change; replatform adopts managed services while keeping most of the application.'],
                    ['Why migrate in waves?', 'Waves limit blast radius and let teams learn from earlier migrations before handling more complex dependencies.'],
                    ['Which pillar covers cost trade-offs?', 'Cost optimization, balanced against reliability, performance, security, and sustainability.'],
                ],
                mcq: [
                    'front' => 'What is a cloud landing zone?',
                    'correct' => 'A governed foundation of accounts, identity, network, and logging',
                    'distractors' => ['A single migrated application', 'A pricing discount on migrated workloads for one year'],
                    'explanation' => 'A landing zone standardises the environment before workloads are deployed.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the move before you start', '500 servers to migrate → one plan per wave', 'One wave at a time limits the risk'],
                    steps: [
                        'Inventory the workloads and their dependencies.',
                        'Group them into small migration waves.',
                        'Move one wave and check it for a week.',
                        'Keep a rollback path for every wave.',
                    ],
                    pair: [
                        'avoid' => 'A one-weekend migration of every workload.',
                        'prefer' => 'Small waves with a tested rollback.',
                    ],
                    tip: 'Dependencies you did not list are the usual cause of a failed wave.',
                    glossary: [
                        'Landing zone' => 'A prepared account and network that new workloads can use.',
                        'Wave' => 'A group of workloads moved together.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'governance-and-compliance',
                title: 'Governance & Compliance',
                lessonTitle: 'Cloud Governance, Compliance, and Data Protection',
                description: 'Make policy enforceable and compliance evidence repeatable.',
                subject: 'Cloud',
                category: 'cloud-security',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Governance is policy expressed as controls',
                introParagraph: 'An organisation needs consistent accounts, network boundaries, logging, and data rules across teams. Governance turns those expectations into enforceable controls and auditable evidence.',
                imageSrc: '/images/lessons/cloud-foundations/governance-compliance.svg',
                imageAlt: 'Diagram of organisation policies, accounts, audit logs, and compliance evidence',
                imageCaption: 'Central guardrails and immutable logs make compliance repeatable.',
                sections: [
                    [
                        'heading' => 'Organisation and guardrails',
                        'body' => 'Use separate accounts or subscriptions per environment and team to limit blast radius. Organisational units group accounts for policy. Service control policies or Azure Policy enforce region, encryption, and network rules. Centralise identity, logging, and security tooling while delegating everyday operations.',
                    ],
                    [
                        'heading' => 'Data protection and residency',
                        'body' => 'Classify data, encrypt it at rest and in transit, and define retention and deletion. Data residency requires storing and processing data in approved geographies, including backups and logs. Understand where managed services replicate and which subprocessors are involved. Minimise the data you collect in the first place.',
                    ],
                    [
                        'heading' => 'Audit evidence and third parties',
                        'body' => 'Enable immutable audit logs and centralise them in a protected account. Map controls to frameworks such as ISO 27001, SOC 2, or GDPR, and collect evidence continuously. Review provider certifications and shared-responsibility documentation. Include breach notification and exit provisions in third-party agreements.',
                    ],
                ],
                callout: 'Compliance is evidence, not a dashboard badge.',
                objectives: ['Design accounts and policy guardrails for governance', 'Apply data residency, encryption, and retention controls', 'Produce audit evidence and assess third-party risk'],
                takeaways: ['Account boundaries are a primary blast-radius control.', 'Residency includes backups, logs, and provider replication.', 'Evidence should be generated continuously, not assembled before an audit.'],
                basicPairs: [
                    ['What does data residency require?', 'Storing and processing data only in approved geographic locations, including backups and logs.'],
                    ['What do service control policies do?', 'Set maximum permissions or guardrails across accounts in an organisation.'],
                    ['Why centralise audit logs?', 'An attacker with account access could delete local logs; a protected central account preserves evidence.'],
                    ['What is the shared-responsibility relevance to compliance?', 'The provider\'s certifications cover its layer, but customers must still prove controls for their data and configuration.'],
                ],
                mcq: [
                    'front' => 'What does data residency require?',
                    'correct' => 'Keeping data in approved geographic locations',
                    'distractors' => ['Encrypting data only', 'Deleting all backups and encryption keys after use'],
                    'explanation' => 'Residency constrains where data is stored and processed, including replicas and backups.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the rules that apply before you build', '1 workload under 4 rule sets → 4 sets of evidence', 'Policy as code checks all 4 on every change'],
                    steps: [
                        'List the data classes and the rules for each.',
                        'Write the rules as policy in code.',
                        'Check every deployment against the policy.',
                        'Keep the evidence where an auditor can read it.',
                    ],
                    pair: [
                        'avoid' => 'A spreadsheet as the only record of compliance.',
                        'prefer' => 'Policy checks that block a non-compliant change.',
                    ],
                    tip: 'A policy check that runs before deployment costs less than a finding after it.',
                    glossary: [
                        'Residency' => 'The rule that data must stay in a named country or region.',
                        'Policy as code' => 'Rules written and tested like software.',
                    ],
                ),
            ),
        ];
    }
}
