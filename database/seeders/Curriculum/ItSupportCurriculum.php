<?php

namespace Database\Seeders\Curriculum;

class ItSupportCurriculum extends CourseCurriculum
{
    public function course(): array
    {
        return [
            'name' => 'IT Support & Service Management',
            'description' => 'Build practical service-desk skills: troubleshooting, hardware, operating systems, networking, endpoints, tickets, SLAs, ITIL, security, backup, documentation, and automation.',
            'module_title' => 'IT Support Foundations',
            'module_description' => 'Twelve lessons covering structured troubleshooting, hardware and OS support, networking, endpoint management, service desk operations, SLAs, ITIL, security, recovery, and automation.',
            'learner_badge_name' => 'IT Support Specialist',
            'learner_badge_description' => 'Completed all 12 lessons in IT Support & Service Management.',
        ];
    }

    public function categories(): array
    {
        return [
            [
                'name' => 'Hardware & Recovery',
                'slug' => 'support-hardware',
                'description' => 'Hardware diagnostics, peripherals, backup, and recovery.',
                'sort_order' => 1,
            ],
            [
                'name' => 'Systems & Endpoints',
                'slug' => 'support-os',
                'description' => 'Operating systems, accounts, permissions, and endpoint management.',
                'sort_order' => 2,
            ],
            [
                'name' => 'Network Support',
                'slug' => 'support-networking',
                'description' => 'IP, DNS, DHCP, Wi-Fi, VPN, and connectivity diagnosis.',
                'sort_order' => 3,
            ],
            [
                'name' => 'Service Management',
                'slug' => 'support-service',
                'description' => 'Tickets, SLAs, ITIL, security response, documentation, and automation.',
                'sort_order' => 4,
            ],
        ];
    }

    public function topics(): array
    {
        return [
            $this->topic(
                slug: 'support-role-and-troubleshooting',
                title: 'Support & Troubleshooting',
                lessonTitle: 'The Support Role and Structured Troubleshooting',
                description: 'Diagnose technical problems methodically while keeping users informed.',
                subject: 'IT Support',
                category: 'support-hardware',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Troubleshooting is a method, not a hunch',
                introParagraph: 'Effective support combines technical diagnosis with clear communication. A repeatable process prevents random changes and preserves evidence when a problem escalates.',
                imageSrc: '/images/lessons/it-support/support-troubleshooting.svg',
                imageAlt: 'Diagram of identify, theorize, test, resolve, verify, and document steps',
                imageCaption: 'Each troubleshooting step narrows the problem and records evidence.',
                sections: [
                    [
                        'heading' => 'The support role',
                        'body' => 'Support staff diagnose incidents, fulfil requests, maintain knowledge, and protect users and data. Expectations include response times, professional communication, and accurate records. Escalation is a normal part of the role, not a failure; escalate when scope, access, or expertise exceeds your responsibility.',
                    ],
                    [
                        'heading' => 'A repeatable method',
                        'body' => 'Identify the symptom and scope, gather evidence, form a testable theory, and change one variable at a time. Establish a plan and rollback before making risky changes. Verify the fix with the user, then document the cause and resolution. Ask what changed recently before replacing hardware.',
                    ],
                    [
                        'heading' => 'Communication and safety',
                        'body' => 'Explain what you are doing and set expectations for the next update. Avoid blame and jargon. Protect data before reinstalling or resetting anything, and confirm authorization for destructive actions. If a security incident is suspected, preserve evidence and follow the incident process rather than improvising.',
                    ],
                ],
                callout: 'Ask what changed before replacing hardware.',
                objectives: ['Apply a structured troubleshooting method', 'Communicate status and escalate appropriately', 'Protect data and evidence during intervention'],
                takeaways: ['Change one variable at a time.', 'Verification with the user is part of resolution.', 'Suspected security incidents follow a separate process.'],
                basicPairs: [
                    ['What is the first step in structured troubleshooting?', 'Identifying and scoping the symptom before changing anything.'],
                    ['Why change one variable at a time?', 'It preserves evidence and makes the cause of a change in behaviour identifiable.'],
                    ['What should you do before a destructive fix?', 'Confirm authorization and ensure important data is backed up or preserved.'],
                    ['When should a ticket be escalated?', 'When it exceeds your access, expertise, authority, or the target resolution time.'],
                ],
                mcq: [
                    'front' => 'Why change one variable at a time during troubleshooting?',
                    'correct' => 'To identify which change affects the symptom',
                    'distractors' => ['To finish faster by skipping tests', 'To avoid documenting the fix'],
                    'explanation' => 'Isolating variables preserves evidence and makes cause and effect clear.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the variables before you change anything', '5 changes at once → 5 suspects if it breaks', '1 change at a time → 1 suspect'],
                    steps: [
                        'Write down what the user sees and hears.',
                        'Ask what changed most recently.',
                        'Reproduce the fault with one condition at a time.',
                        'Test the fix with the user present.',
                    ],
                    pair: [
                        'avoid' => 'A reboot as the first step of every ticket.',
                        'prefer' => 'One tested change at a time with a note.',
                    ],
                    tip: 'If the fault vanishes in the office, the environment is a variable too.',
                    glossary: [
                        'Isolate the variable' => 'Change one thing and observe each result.',
                        'Reproduce' => 'Making the fault happen again on purpose.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'hardware-and-peripherals',
                title: 'Hardware & Peripherals',
                lessonTitle: 'Hardware, Peripherals, and Diagnostics',
                description: 'Isolate failures across power, components, connectors, and drivers.',
                subject: 'IT Support',
                category: 'support-hardware',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Follow power and signal',
                introParagraph: 'Most hardware faults occur at boundaries: power delivery, cabling, connectors, or drivers. A layered check finds them faster than swapping components at random.',
                imageSrc: '/images/lessons/it-support/hardware-peripherals.svg',
                imageAlt: 'Diagram of power supply, motherboard components, POST diagnostics, and peripherals',
                imageCaption: 'Verify power, seating, cabling, and firmware before replacing parts.',
                sections: [
                    [
                        'heading' => 'Core components',
                        'body' => 'The CPU executes instructions, RAM holds active data, storage retains data, and the power supply converts AC to regulated DC. Motherboards connect components and provide firmware. Thermal paste and airflow prevent throttling. Match memory type and power capacity to the system before upgrading.',
                    ],
                    [
                        'heading' => 'POST and diagnostics',
                        'body' => 'The power-on self-test checks basic hardware before boot. Beep codes, LEDs, and firmware diagnostics identify failed components. No power suggests supply, cable, or board; repeated beeps may indicate memory. Reseat components and cables, test with known-good parts, and record serial numbers before replacement.',
                    ],
                    [
                        'heading' => 'Peripherals and drivers',
                        'body' => 'Check cable and port type, then device power, then operating-system recognition. Device Manager or system logs reveal driver errors. Use signed drivers from the vendor and remove old drivers when replacing hardware. For printers and docks, test with a second cable or host to isolate the fault.',
                    ],
                ],
                callout: 'Start with power, cabling, and the simplest explanation.',
                objectives: ['Identify core hardware components and constraints', 'Interpret POST and diagnostic signals', 'Isolate peripheral and driver failures'],
                takeaways: ['Power and seating faults mimic component failures.', 'POST signals narrow the fault before the OS loads.', 'Vendor-signed drivers reduce compatibility and security risk.'],
                basicPairs: [
                    ['What does POST check?', 'Basic hardware required to boot, before the operating system starts.'],
                    ['What is the first check for a device that is not detected?', 'Power, cable, and port connection, followed by OS recognition and drivers.'],
                    ['Why use vendor-signed drivers?', 'They are validated for the hardware and reduce compatibility and tampering risk.'],
                    ['What symptom suggests overheating?', 'Unexpected shutdowns, throttling, or fan noise under load.'],
                ],
                mcq: [
                    'front' => 'What does POST verify?',
                    'correct' => 'Basic hardware needed to boot',
                    'distractors' => ['User passwords', 'Application updates'],
                    'explanation' => 'The power-on self-test checks core hardware before the OS loads.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the swaps before you replace parts', '1 beep code → check the manual for that code', '3 random parts swapped → 3 unknowns left'],
                    steps: [
                        'Run the power-on self-test first.',
                        'Swap one part against a known-good one.',
                        'Track each part you swap in the ticket.',
                        'Retest the fault before you return the machine.',
                    ],
                    pair: [
                        'avoid' => 'A new motherboard ordered on a guess.',
                        'prefer' => 'A known-good part swapped in to prove the fault.',
                    ],
                    tip: 'A beep code or a diagnostic LED often names the failed part.',
                    glossary: [
                        'POST' => 'The power-on self-test a machine runs before the OS loads.',
                        'Known-good' => 'A part or cable proven to work elsewhere.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'operating-systems-and-users',
                title: 'OS, Accounts & Permissions',
                lessonTitle: 'Operating Systems, Accounts, and Permissions',
                description: 'Manage systems and access without creating new risk.',
                subject: 'IT Support',
                category: 'support-os',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Accounts are the control plane',
                introParagraph: 'Operating systems mediate hardware, applications, and user access. Most support work involves accounts, permissions, updates, and configuration rather than deep kernel internals.',
                imageSrc: '/images/lessons/it-support/os-accounts.svg',
                imageAlt: 'Diagram of user accounts, groups, permissions, updates, and application installation',
                imageCaption: 'Least privilege and clear group membership reduce both risk and support load.',
                sections: [
                    [
                        'heading' => 'OS roles and file systems',
                        'body' => 'The OS schedules processes, manages memory and storage, and exposes device interfaces. File systems control naming, permissions, and metadata. Know the difference between local accounts and directory identities. System logs record authentication, application, and hardware events useful for diagnosis.',
                    ],
                    [
                        'heading' => 'Accounts, groups, and privilege',
                        'body' => 'Assign permissions through groups rather than individual overrides. Apply least privilege and separate administrative from everyday accounts. UAC and sudo provide elevation prompts but are not a substitute for access review. Disable or remove accounts promptly when roles change or staff leave.',
                    ],
                    [
                        'heading' => 'Updates and software',
                        'body' => 'Patch operating systems, browsers, and applications on a defined cadence. Test critical updates before broad rollout. Install software from approved sources and verify licensing. Removing a program may leave services or startup entries behind, so verify the change rather than assuming success.',
                    ],
                ],
                callout: 'Least privilege prevents support tickets and breaches.',
                objectives: ['Navigate OS components and logs', 'Manage access through groups and least privilege', 'Apply safe update and software practices'],
                takeaways: ['Group-based permissions are easier to audit and maintain.', 'Administrative rights should be temporary and intentional.', 'Approved sources and patching reduce malware risk.'],
                basicPairs: [
                    ['Why assign permissions through groups?', 'They are easier to audit, standardize, and maintain than per-user exceptions.'],
                    ['What is least privilege?', 'Granting only the access required for a role or task, for only as long as needed.'],
                    ['Why keep a separate administrative account?', 'It limits exposure when using email, browsing, or everyday applications.'],
                    ['What should be verified after uninstalling software?', 'That related services, startup entries, and residual data are also removed as intended.'],
                ],
                mcq: [
                    'front' => 'What is the principle of least privilege?',
                    'correct' => 'Grant only the access needed for the task',
                    'distractors' => ['Give every user administrator rights', 'Share one support account'],
                    'explanation' => 'Least privilege limits both accidental damage and the impact of compromise.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the accounts before you grant admin', '50 users with local admin → 50 ways to damage the machine', '2 IT accounts → 2'],
                    steps: [
                        'Work as a standard user by default.',
                        'Keep admin accounts separate from daily accounts.',
                        'Approve the one install, then drop back.',
                        'Review who holds admin every quarter.',
                    ],
                    pair: [
                        'avoid' => 'A shared admin password on a classroom door list.',
                        'prefer' => 'Named admin accounts with reviewed installs.',
                    ],
                    tip: 'Malware runs with the rights of the account that starts it.',
                    glossary: [
                        'Least privilege' => 'The smallest access that lets a person do the job.',
                        'Permissions' => 'The rights an account holds inside the system.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'networking-support',
                title: 'Network Support',
                lessonTitle: 'Network Support: IP, DNS, DHCP, and Wi-Fi',
                description: 'Diagnose connectivity from the local link outward.',
                subject: 'IT Support',
                category: 'support-networking',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Work from the host outward',
                introParagraph: 'A connectivity problem can live in the adapter, local network, router, DNS, or remote service. Checking layers in order prevents premature escalation.',
                imageSrc: '/images/lessons/it-support/networking-support.svg',
                imageAlt: 'Diagram of IP configuration, DNS, DHCP, gateway, Wi-Fi, and layered troubleshooting',
                imageCaption: 'Confirm local addressing and gateway reachability before testing external services.',
                sections: [
                    [
                        'heading' => 'IP configuration',
                        'body' => 'Each host needs an IP address, subnet mask, default gateway, and DNS server. The subnet mask determines which destinations are local. A link-local address often signals DHCP failure. Use ipconfig or ip addr to verify configuration before changing it.',
                    ],
                    [
                        'heading' => 'DNS and DHCP',
                        'body' => 'DHCP leases addresses and options; DNS resolves names to addresses. Test by address and by name to distinguish name resolution from routing. Flush the DNS cache and renew the lease when appropriate. A wrong DNS server can make a working connection appear offline.',
                    ],
                    [
                        'heading' => 'Wi-Fi, VPN, and isolation',
                        'body' => 'Check signal strength, band, authentication, and captive portals. VPNs add routes and DNS settings that can break local access. Test one layer at a time: adapter, link, IP, gateway, DNS, and remote service. Capture the exact error rather than relying on \'the internet is down.\'',
                    ],
                ],
                callout: 'Ping the gateway before blaming the internet.',
                objectives: ['Verify IP, gateway, and DNS configuration', 'Distinguish DHCP, DNS, and routing failures', 'Troubleshoot Wi-Fi and VPN connectivity'],
                takeaways: ['A link-local address often means DHCP did not complete.', 'Testing by IP and by name separates DNS from routing.', 'VPNs can change both routes and DNS behaviour.'],
                basicPairs: [
                    ['What does a default gateway do?', 'Forwards traffic destined for networks outside the local subnet.'],
                    ['How do you distinguish DNS from routing failure?', 'Test connectivity to a known IP address and then to its hostname.'],
                    ['What does a 169.254 address usually indicate?', 'The host could not obtain a DHCP lease and assigned itself a link-local address.'],
                    ['What does subnet mask determine?', 'Which addresses are local to the host\'s network.'],
                ],
                mcq: [
                    'front' => 'What does a link-local 169.254 address usually indicate?',
                    'correct' => 'DHCP did not provide a lease',
                    'distractors' => ['DNS is working', 'The VPN is connected'],
                    'explanation' => 'The host self-assigns a link-local address when DHCP fails.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the lease count before you blame the cable', '250 devices on one lease pool → 250 leases to hand out', 'An 8-day pool can empty in hours'],
                    steps: [
                        'Check the cable and the link light first.',
                        'Run ipconfig and read the address held.',
                        'Test the gateway with a ping.',
                        'Test DNS with a known name.',
                    ],
                    pair: [
                        'avoid' => 'A static IP typed onto two machines.',
                        'prefer' => 'A reserved address in the DHCP pool per machine.',
                    ],
                    tip: 'An address in 169.254.0.0/16 means DHCP never answered.',
                    glossary: [
                        'DHCP' => 'The service that hands a machine an address.',
                        'Gateway' => 'The router a machine uses to leave its own network.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'endpoints-and-mobile',
                title: 'Endpoints & Mobile',
                lessonTitle: 'Endpoint Management, Mobile Devices, and Printing',
                description: 'Standardize devices and support them at scale.',
                subject: 'IT Support',
                category: 'support-os',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Managed endpoints are supportable endpoints',
                introParagraph: 'Imaging, patching, remote management, and mobile device management turn one-off fixes into repeatable support.',
                imageSrc: '/images/lessons/it-support/endpoints-mobile.svg',
                imageAlt: 'Diagram of endpoint imaging, patching, remote tools, mobile enrollment, and printing',
                imageCaption: 'Baseline configuration and remote management reduce repeat visits.',
                sections: [
                    [
                        'heading' => 'Provisioning and patching',
                        'body' => 'Use a standard image or provisioning profile with required agents, certificates, and settings. Join devices to the management directory and verify compliance. Patch operating systems and applications centrally. Document exceptions so a manually configured device does not become invisible to support.',
                    ],
                    [
                        'heading' => 'Remote support and mobile',
                        'body' => 'Remote tools require user consent and a secure connection. MDM enrolls mobile devices, enforces passcodes and encryption, distributes apps, and supports selective wipe. Distinguish corporate data from personal data, especially on BYOD devices. Lost-device procedures should be tested before an incident.',
                    ],
                    [
                        'heading' => 'Printing and peripherals',
                        'body' => 'Print problems often involve the queue, driver, network path, or consumables. Clear stuck jobs before reinstalling. Use the vendor driver or a universal driver validated for the model. For shared printers, verify the server queue and permissions, not only the client device.',
                    ],
                ],
                callout: 'Standardize the endpoint so problems become repeatable.',
                objectives: ['Provision and patch managed endpoints', 'Support mobile devices with MDM controls', 'Diagnose printing and peripheral queues'],
                takeaways: ['Compliance baselines make drift visible.', 'BYOD requires clear separation of personal and corporate data.', 'Print queues and permissions are common failure points.'],
                basicPairs: [
                    ['What does MDM provide?', 'Enrollment, policy enforcement, app distribution, and remote wipe for mobile devices.'],
                    ['Why clear stuck print jobs before reinstalling a driver?', 'A corrupt queue can reproduce the failure even after the driver is replaced.'],
                    ['What is selective wipe?', 'Removing corporate data and profiles from a device while leaving personal data intact.'],
                    ['Why document manual endpoint exceptions?', 'They otherwise bypass standardization and become invisible to patching and support.'],
                ],
                mcq: [
                    'front' => 'What does MDM primarily manage?',
                    'correct' => 'Mobile device policy, apps, and corporate data',
                    'distractors' => ['Physical printer toner', 'Network cabling, switches, and office hardware'],
                    'explanation' => 'Mobile device management enrolls devices and enforces configuration and data controls.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the devices before you set a policy', '500 phones with no encryption → 500 policy gaps', '1 enrolment profile → the same settings on all 500'],
                    steps: [
                        'Enrol the device in management.',
                        'Push the required settings profile.',
                        'Confirm the profile applied on the device.',
                        'Test the wipe or lock path before you need it.',
                    ],
                    pair: [
                        'avoid' => 'A lost phone with customer mail and no remote wipe.',
                        'prefer' => 'An enrolled device that can be locked and wiped at once.',
                    ],
                    tip: 'A policy nobody can prove applied is only a hope.',
                    glossary: [
                        'MDM' => 'Management that enrols devices and pushes settings.',
                        'Enrolment' => 'Registering a device so it accepts those settings.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'service-desk-and-ticketing',
                title: 'Service Desk & Tickets',
                lessonTitle: 'Service Desk Operations and Ticket Quality',
                description: 'Capture enough evidence to resolve problems and improve the service.',
                subject: 'IT Support',
                category: 'support-service',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'The ticket is the system of record',
                introParagraph: 'A ticket coordinates work, records decisions, and creates data for improvement. Poor ticket quality causes repeated questions, misrouted work, and lost knowledge.',
                imageSrc: '/images/lessons/it-support/service-desk.svg',
                imageAlt: 'Diagram of ticket intake, categorization, prioritization, resolution, and closure',
                imageCaption: 'Clear symptoms, impact, and reproduction steps make tickets actionable.',
                sections: [
                    [
                        'heading' => 'Intake and categorization',
                        'body' => 'Capture the requester, affected service, symptom, impact, and timing. Distinguish incidents from service requests. Use consistent categories so reporting is meaningful. Set expectations for the next update, and avoid asking the user to repeat information already provided.',
                    ],
                    [
                        'heading' => 'Writing an actionable ticket',
                        'body' => 'Record exact error messages, reproduction steps, device and account identifiers, and what has already been tried. Separate observations from assumptions. Link related incidents without merging unrelated requests. Update the ticket when the state changes, not only at closure.',
                    ],
                    [
                        'heading' => 'Resolution and closure',
                        'body' => 'Confirm the fix with the requester and record the root cause or workaround. Add reusable knowledge when the issue is likely to recur. Close with the agreed resolution code. Reopen rather than creating duplicates when the same issue returns within a short window.',
                    ],
                ],
                callout: 'A ticket is a record of evidence, not a chat log.',
                objectives: ['Capture complete and consistent ticket information', 'Separate incidents from service requests', 'Close tickets with verification and reusable knowledge'],
                takeaways: ['Impact and urgency should be explicit and consistent.', 'Exact error text is more useful than a paraphrase.', 'Closure requires user confirmation and a clear resolution record.'],
                basicPairs: [
                    ['What is the difference between an incident and a service request?', 'An incident is an unplanned disruption; a request is a standard ask such as access or new equipment.'],
                    ['What should a ticket include besides the symptom?', 'Impact, timing, exact errors, affected identifiers, and troubleshooting already attempted.'],
                    ['Why use consistent categories?', 'They enable trend reporting, routing, and meaningful service metrics.'],
                    ['What should happen before closing a ticket?', 'Confirm the resolution with the requester and record the cause or workaround.'],
                ],
                mcq: [
                    'front' => 'What distinguishes an incident from a service request?',
                    'correct' => 'An incident is an unplanned disruption; a request is a standard ask',
                    'distractors' => ['An incident always has higher priority', 'A request is always an outage with service impact'],
                    'explanation' => 'Incidents restore service; requests fulfil standard needs.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the ticket volume before you triage', '200 tickets a day with 3 people → about 67 each', 'A good first note cuts the replies needed'],
                    steps: [
                        'Say what the user needs in one clear sentence.',
                        'Mark the record as an incident or a request.',
                        'Set the priority from impact and urgency.',
                        'Write the resolution before you close it.',
                    ],
                    pair: [
                        'avoid' => 'A ticket closed with no note of the fix.',
                        'prefer' => 'A ticket that names the cause and the check used.',
                    ],
                    tip: 'The next agent reads your note at 2 a.m.; write for them.',
                    glossary: [
                        'Incident' => 'A failure that interrupts service for a user.',
                        'Request' => 'A standard need, such as a new account or laptop.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'slas-and-incident-priority',
                title: 'SLAs & Priority',
                lessonTitle: 'SLAs, Priority, and Incident Escalation',
                description: 'Set expectations and route urgent work consistently.',
                subject: 'IT Support',
                category: 'support-service',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Priority is a decision, not a feeling',
                introParagraph: 'An SLA defines the service commitment; priority determines the order of work. Impact and urgency combine to produce a consistent priority.',
                imageSrc: '/images/lessons/it-support/slas-priority.svg',
                imageAlt: 'Diagram of SLA targets, impact-urgency matrix, major incident, and escalation paths',
                imageCaption: 'Impact and urgency produce priority, which drives response and resolution targets.',
                sections: [
                    [
                        'heading' => 'SLAs and OLAs',
                        'body' => 'A service level agreement commits to measurable targets such as response and restoration time. An operational level agreement coordinates internal teams that support the SLA. Define business hours, exclusions, and measurement points. Response time is not the same as resolution time.',
                    ],
                    [
                        'heading' => 'Impact and urgency',
                        'body' => 'Impact reflects how many users and which services are affected; urgency reflects how quickly the business needs resolution. A single VIP outage may be high urgency but limited impact. A broad outage is high impact even if individual users are not yet complaining. Use a documented matrix.',
                    ],
                    [
                        'heading' => 'Major incidents and escalation',
                        'body' => 'Declare a major incident when impact is severe, assign an incident manager, and communicate at a predictable cadence. Functional escalation brings expertise; hierarchical escalation brings authority. Keep the ticket updated and separate technical work from stakeholder communication.',
                    ],
                ],
                callout: 'Priority is impact times urgency, not the loudest requester.',
                objectives: ['Interpret SLA, OLA, response, and resolution targets', 'Assign priority using impact and urgency', 'Run major-incident communication and escalation'],
                takeaways: ['Response time is not resolution time.', 'Impact and urgency are assessed independently.', 'Major incidents need a communication cadence and a coordinator.'],
                basicPairs: [
                    ['What is the difference between response and resolution time?', 'Response is the first meaningful reply; resolution is restoration or fulfilment.'],
                    ['What does impact measure?', 'How broadly users or business services are affected.'],
                    ['What does an OLA do?', 'Coordinates internal teams whose commitments support the external SLA.'],
                    ['When should a major incident be declared?', 'When service impact is severe enough to require coordinated response and communication.'],
                ],
                mcq: [
                    'front' => 'What is the difference between response time and resolution time?',
                    'correct' => 'Response is the first meaningful reply; resolution restores service',
                    'distractors' => ['They are identical in every service report, with no distinction made', 'Response measures only email delivery'],
                    'explanation' => 'An SLA can commit separately to acknowledgement and restoration targets.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the minutes in the target before you promise', 'A 4-hour response → 240 minutes to answer', 'Acknowledged at 10 minutes → 230 to spare'],
                    steps: [
                        'Read impact and urgency from the ticket.',
                        'Set the priority from the agreed matrix.',
                        'Acknowledge within the response target.',
                        'Escalate before the restoration clock runs out.',
                    ],
                    pair: [
                        'avoid' => 'Every ticket at the highest priority.',
                        'prefer' => 'A priority matrix the whole team uses.',
                    ],
                    tip: 'When everything is critical, nothing is — and the queue sorts itself badly.',
                    glossary: [
                        'SLA' => 'A service target promised to the customer.',
                        'Escalation' => 'Raising a ticket to a senior owner before the deadline.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'itil-and-service-management',
                title: 'ITIL & Service Management',
                lessonTitle: 'ITIL, Service Management, and Change Control',
                description: 'Connect day-to-day support to stable, governed services.',
                subject: 'IT Support',
                category: 'support-service',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Support is part of a service lifecycle',
                introParagraph: 'ITIL-style practices separate incidents, problems, changes, and requests so each is handled with the right process and authority.',
                imageSrc: '/images/lessons/it-support/itil-service-management.svg',
                imageAlt: 'Diagram of incident, problem, change, request, service catalog, and CMDB',
                imageCaption: 'Incidents restore service; problems remove causes; changes control risk.',
                sections: [
                    [
                        'heading' => 'Incident, problem, and request',
                        'body' => 'Incident management restores service quickly. Problem management investigates root causes and known errors. Request fulfilment handles standard asks through a catalog. Confusing these processes leads to either slow restoration or uncontrolled changes.',
                    ],
                    [
                        'heading' => 'Change enablement',
                        'body' => 'A change modifies a service or configuration. Standard changes are pre-approved and low risk; normal changes require assessment; emergency changes need expedited approval and later review. Assess impact, rollback, testing, and communication. A change record is not a guarantee that the change is safe.',
                    ],
                    [
                        'heading' => 'Service catalog and CMDB',
                        'body' => 'The service catalog defines what users can request and the associated commitments. A configuration management database records configuration items and dependencies. Accurate relationships speed impact analysis and major-incident diagnosis. Stale CMDB data is worse than acknowledged uncertainty.',
                    ],
                ],
                callout: 'Fix the incident; investigate the problem.',
                objectives: ['Distinguish incident, problem, request, and change', 'Apply change risk and approval controls', 'Use service catalog and CMDB data for impact analysis'],
                takeaways: ['Fast restoration and root-cause investigation are different goals.', 'Standard changes still need defined eligibility.', 'A CMDB is only useful when its relationships are maintained.'],
                basicPairs: [
                    ['What is the goal of problem management?', 'Find and address the underlying cause of recurring incidents.'],
                    ['What is a standard change?', 'A pre-approved, low-risk change with a documented procedure.'],
                    ['What does a CMDB record?', 'Configuration items and their relationships, used for impact and dependency analysis.'],
                    ['What is a known error?', 'A problem with a documented root cause and workaround that is not yet permanently resolved.'],
                ],
                mcq: [
                    'front' => 'What is the primary goal of problem management?',
                    'correct' => 'Remove the underlying cause of incidents',
                    'distractors' => ['Restore service as quickly as possible', 'Approve every change'],
                    'explanation' => 'Problem management investigates causes; incident management restores service.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the repeats before you open a problem', '5 similar incidents in a month → 1 recurring cause', '1 review a week → the causes can be named'],
                    steps: [
                        'Restore service with the incident process first.',
                        'Group incidents that share a cause.',
                        'Open a problem record for the cause.',
                        'Raise the change that removes the cause.',
                    ],
                    pair: [
                        'avoid' => 'A permanent workaround with no problem record.',
                        'prefer' => 'A problem record that ends in a change.',
                    ],
                    tip: 'Three repeats is a pattern asking to be investigated.',
                    glossary: [
                        'Problem management' => 'Finding and removing the cause behind incidents.',
                        'Change control' => 'The review that approves a change before it runs.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'security-and-data-protection',
                title: 'Security & Data Protection',
                lessonTitle: 'Endpoint Security, Phishing, and Data Protection',
                description: 'Recognize common attacks and respond without making them worse.',
                subject: 'IT Support',
                category: 'support-service',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Users are both target and sensor',
                introParagraph: 'Most support-visible attacks arrive through email, browsers, removable media, or stolen credentials. Fast reporting and containment limit damage.',
                imageSrc: '/images/lessons/it-support/security-data-protection.svg',
                imageAlt: 'Diagram of phishing, malware, MFA, patching, encryption, and incident reporting',
                imageCaption: 'Layered controls and fast reporting reduce the blast radius of an attack.',
                sections: [
                    [
                        'heading' => 'Phishing and malware',
                        'body' => 'Phishing uses urgency, authority, or familiarity to elicit clicks or credentials. Verify the sender and destination rather than trusting display names. Malware can arrive through attachments, downloads, or macros. Do not open suspicious attachments or disable security controls to \'test\' them.',
                    ],
                    [
                        'heading' => 'Identity and endpoint controls',
                        'body' => 'Enable MFA, patch promptly, and remove unnecessary local administrator rights. Encrypt laptops and mobile devices. Use approved password managers rather than shared credentials. Endpoint protection helps but does not replace user reporting and least privilege.',
                    ],
                    [
                        'heading' => 'Incident response and privacy',
                        'body' => 'If compromise is suspected, disconnect only as directed by the incident process, preserve evidence, and report immediately. Do not delete files or run untrusted cleanup tools. Handle personal data according to policy, share only on a need-to-know basis, and document the timeline.',
                    ],
                ],
                callout: 'Report suspected phishing quickly; speed limits damage.',
                objectives: ['Recognize phishing and malware delivery patterns', 'Apply MFA, patching, and least-privilege controls', 'Respond to suspected compromise and protect data'],
                takeaways: ['Display names and domains can be spoofed.', 'MFA and patching reduce credential and exploit risk.', 'Preserve evidence instead of improvising cleanup.'],
                basicPairs: [
                    ['What is a common sign of phishing?', 'Urgency or authority pressure combined with a link or attachment that does not match the claimed sender.'],
                    ['Why is MFA important?', 'A stolen password alone is less likely to grant access.'],
                    ['What should you do first after clicking a suspicious link?', 'Report it immediately and follow the incident process; do not hide the mistake.'],
                    ['Why preserve evidence during a suspected compromise?', 'It supports investigation, containment, and any required reporting.'],
                ],
                mcq: [
                    'front' => 'What is the safest first action after a suspected phishing click?',
                    'correct' => 'Report it immediately through the incident process',
                    'distractors' => ['Delete all email and evidence', 'Disable endpoint protection and clear the local evidence'],
                    'explanation' => 'Fast reporting enables containment while evidence is preserved.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the spread before you contain', '1 infected host per hour → 8 by the end of a shift', 'Contained in 10 minutes → 1'],
                    steps: [
                        'Tell the security team at once.',
                        'Disconnect the device from the network.',
                        'Leave the evidence where it is.',
                        'Note the time and the symptoms.',
                    ],
                    pair: [
                        'avoid' => 'A full format before anyone looks at the device.',
                        'prefer' => 'Isolation first, evidence kept for review.',
                    ],
                    tip: 'A user who reports fast loses nothing; delay costs everyone.',
                    glossary: [
                        'Containment' => 'Stopping the spread while evidence is kept.',
                        'Phishing' => 'A message that tricks a person into handing over access.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'backup-and-recovery',
                title: 'Backup & Recovery',
                lessonTitle: 'Backup, Restore Testing, and Business Continuity',
                description: 'Protect data with recovery objectives that the business has agreed.',
                subject: 'IT Support',
                category: 'support-hardware',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Recovery is the requirement',
                introParagraph: 'Backups exist to restore service and data. RPO and RTO translate business tolerance into technical design, and only tested restores prove the design works.',
                imageSrc: '/images/lessons/it-support/backup-recovery.svg',
                imageAlt: 'Diagram of 3-2-1 backups, RPO, RTO, restore testing, and continuity planning',
                imageCaption: 'Copies, separation, and tested restores turn backup policy into recoverability.',
                sections: [
                    [
                        'heading' => 'RPO, RTO, and the 3-2-1 rule',
                        'body' => 'Recovery point objective defines acceptable data loss; recovery time objective defines acceptable downtime. The 3-2-1 rule keeps three copies, on two media, with one off-site. Immutable or offline copies protect against ransomware. Match backup frequency and retention to the stated objectives.',
                    ],
                    [
                        'heading' => 'Backup types and restoration',
                        'body' => 'Full backups copy everything; incremental backups capture changes since the last backup; differential backups capture changes since the last full. Restore chains depend on the sequence. Test restores to a clean environment and measure actual recovery time, not just backup success.',
                    ],
                    [
                        'heading' => 'Continuity and communication',
                        'body' => 'A business continuity plan covers people, facilities, communications, and alternate processes, not only servers. Define decision authority and contact methods that do not depend on the failed system. Review after exercises and incidents. A backup that has never been restored is an untested assumption.',
                    ],
                ],
                callout: 'An untested backup is only a hope.',
                objectives: ['Translate RPO and RTO into backup design', 'Compare full, incremental, and differential backups', 'Test restoration and support continuity planning'],
                takeaways: ['RPO measures data loss; RTO measures downtime.', 'Off-site and immutable copies defend against site loss and ransomware.', 'Restore tests validate both data and procedure.'],
                basicPairs: [
                    ['What does RPO define?', 'The maximum acceptable amount of data loss, measured in time.'],
                    ['What does RTO define?', 'The target time to restore service after a disruption.'],
                    ['Why keep an off-site or immutable backup copy?', 'It survives site-wide damage and ransomware that encrypts connected systems.'],
                    ['What is the only proof that a backup is recoverable?', 'A successful restore test into a clean environment.'],
                ],
                mcq: [
                    'front' => 'What does RPO measure?',
                    'correct' => 'Acceptable data loss',
                    'distractors' => ['Acceptable downtime', 'Backup compression ratio'],
                    'explanation' => 'Recovery point objective defines how much recent data the business can afford to lose.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the loss before you choose a backup', 'A 24-hour RPO → up to one day of work lost', 'A 15-minute RPO → 15 minutes'],
                    steps: [
                        'Ask how much recent data can be lost.',
                        'Write the recovery point and recovery time targets.',
                        'Test a restore on a schedule.',
                        'Keep one copy offline.',
                    ],
                    pair: [
                        'avoid' => 'Backups that live beside the live data.',
                        'prefer' => 'Backups with one offline copy and a tested restore.',
                    ],
                    tip: 'An untested backup is only a hope.',
                    glossary: [
                        'RPO' => 'The most data a business can afford to lose.',
                        'RTO' => 'The longest time a service may stay down.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'documentation-and-knowledge',
                title: 'Documentation & Knowledge',
                lessonTitle: 'Runbooks, Ticket Notes, and Knowledge Management',
                description: 'Turn resolved work into reusable operational knowledge.',
                subject: 'IT Support',
                category: 'support-service',
                estimatedMinutes: 30,
                lessonMinutes: 17,
                introHeading: 'Documentation is part of the fix',
                introParagraph: 'Knowledge that lives only with one technician is a single point of failure. Good documentation lets others reproduce, verify, and improve the work.',
                imageSrc: '/images/lessons/it-support/documentation-knowledge.svg',
                imageAlt: 'Diagram of runbooks, ticket notes, knowledge articles, versioning, and review',
                imageCaption: 'Clear steps, preconditions, and verification make knowledge reusable.',
                sections: [
                    [
                        'heading' => 'Runbooks and procedures',
                        'body' => 'A runbook states the purpose, prerequisites, access required, steps, verification, and rollback. Use exact commands and paths where safe, and explain why a step matters. Avoid embedding secrets. A procedure that only works for its author is not operationally complete.',
                    ],
                    [
                        'heading' => 'Ticket notes and knowledge articles',
                        'body' => 'Ticket notes record observations, actions, and outcomes chronologically. Knowledge articles generalize the solution: symptoms, cause, resolution, and related issues. Write for search by including the terms users and technicians actually use. Link the article to the ticket.',
                    ],
                    [
                        'heading' => 'Review and maintenance',
                        'body' => 'Assign an owner and review date to important articles. Version changes when systems or procedures change. Retire misleading content rather than leaving it searchable. Measure usefulness through feedback, reuse, and reduced repeat contacts.',
                    ],
                ],
                callout: 'Write for the next person, who may be you at 2 a.m.',
                objectives: ['Write executable runbooks with verification and rollback', 'Capture actionable ticket notes and knowledge articles', 'Maintain and retire documentation deliberately'],
                takeaways: ['Prerequisites and verification are part of the procedure.', 'Knowledge articles should generalize beyond one ticket.', 'Stale documentation actively causes incidents.'],
                basicPairs: [
                    ['What should a runbook include besides steps?', 'Purpose, prerequisites, access, verification, and rollback.'],
                    ['Why include user-facing symptoms in a knowledge article?', 'They help future technicians find the article using the words reported at intake.'],
                    ['Why assign review dates to knowledge articles?', 'Systems change, and unreviewed procedures can become unsafe or misleading.'],
                    ['Why avoid secrets in runbooks?', 'Documentation is widely accessible and often copied; secrets require controlled storage.'],
                ],
                mcq: [
                    'front' => 'What makes a runbook operationally complete?',
                    'correct' => 'Prerequisites, verification, and rollback alongside the steps',
                    'distractors' => ['Only a list of commands', 'A screenshot of the setup screen with no written verification steps'],
                    'explanation' => 'A safe procedure states what is needed, how success is verified, and how to recover.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the steps a new agent would guess', '6 steps with 2 guessed → 2 wrong turns', '0 guessed → the procedure works at night'],
                    steps: [
                        'Name the trigger for the procedure.',
                        'List the checks in the order to run them.',
                        'State how success is verified.',
                        'Say how to undo the steps if needed.',
                    ],
                    pair: [
                        'avoid' => 'A runbook that says just fix it.',
                        'prefer' => 'A runbook a new agent can run alone.',
                    ],
                    tip: 'Untested knowledge is a rumour, however correct it sounds.',
                    glossary: [
                        'Runbook' => 'A written procedure for a repeated task.',
                        'Knowledge article' => 'A short, searchable answer to a repeat question.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'automation-and-continuous-improvement',
                title: 'Automation & Improvement',
                lessonTitle: 'Support Automation and Continuous Improvement',
                description: 'Reduce repeat work without hiding judgment or risk.',
                subject: 'IT Support',
                category: 'support-service',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Automate the repeatable, escalate the judgment',
                introParagraph: 'Automation is valuable when a task is frequent, stable, and verifiable. It should reduce toil and error, not remove accountability.',
                imageSrc: '/images/lessons/it-support/automation-improvement.svg',
                imageAlt: 'Diagram of scripting, self-service, metrics, root-cause analysis, and improvement cycles',
                imageCaption: 'Measure the process, automate the stable path, and keep humans accountable for exceptions.',
                sections: [
                    [
                        'heading' => 'Choosing automation candidates',
                        'body' => 'Look for high-volume, rule-based, time-consuming tasks with clear success criteria. Start with read-only diagnostics and password or access workflows. Estimate maintenance cost, not only development time. Keep a manual path for exceptions and document how to stop or reverse automation.',
                    ],
                    [
                        'heading' => 'Scripts and idempotency',
                        'body' => 'Scripts should validate inputs, log actions, fail safely, and be safe to rerun. Idempotent operations avoid duplicate accounts or repeated changes. Never hard-code credentials. Test in a non-production scope and require approval for destructive actions. Version scripts alongside the systems they change.',
                    ],
                    [
                        'heading' => 'Metrics and improvement',
                        'body' => 'Track first-contact resolution, reopen rate, backlog age, SLA attainment, and satisfaction. Pair quantitative metrics with ticket sampling to understand quality. Use recurring incidents to drive problem management and automation. Avoid targets that encourage closing tickets rather than solving problems.',
                    ],
                ],
                callout: 'Automate the repeatable; escalate the judgment.',
                objectives: ['Select safe, high-value automation candidates', 'Write idempotent, auditable support scripts', 'Use service metrics to drive improvement'],
                takeaways: ['Automation needs clear success criteria and a rollback path.', 'Idempotency makes reruns safe.', 'Metrics can be gamed if they reward closure over resolution.'],
                basicPairs: [
                    ['What makes a task a good automation candidate?', 'High volume, stable rules, clear success criteria, and manageable maintenance cost.'],
                    ['Why should automation be idempotent?', 'Rerunning it should not duplicate changes or create inconsistent state.'],
                    ['Which metric reveals tickets reopened after closure?', 'The reopen rate.'],
                    ['Why pair metrics with ticket sampling?', 'Numbers show trends but not whether the work was correct or empathetic.'],
                ],
                mcq: [
                    'front' => 'Why should support automation be idempotent?',
                    'correct' => 'Rerunning it should not duplicate changes',
                    'distractors' => ['It makes tickets shorter', 'It removes the need for testing'],
                    'explanation' => 'Idempotent operations produce the same state when repeated.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the hours automation returns each month', 'A 10-minute task run 40 times → 6.7 hours logged', 'Automated once → minutes for the same 40 runs'],
                    steps: [
                        'Pick the most repeated manual task.',
                        'Write it as a script that can run twice.',
                        'Test it on one device first.',
                        'Log each run and review the failures.',
                    ],
                    pair: [
                        'avoid' => 'A script that can only be run once safely.',
                        'prefer' => 'A script that gives the same state on a second run.',
                    ],
                    tip: 'If running it twice breaks things, it is not automation yet.',
                    glossary: [
                        'Idempotent' => 'Safe to run again with the same result.',
                        'Automation' => 'A script that does a repeated task without a person.',
                    ],
                ),
            ),
        ];
    }
}
