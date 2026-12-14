<?php

namespace Database\Seeders\Curriculum;

class CybersecurityCurriculum extends CourseCurriculum
{
    public function course(): array
    {
        return [
            'name' => 'Cybersecurity & Information Assurance Fundamentals',
            'description' => 'Learn the principles, threats, controls, and operational practices behind defensible security. From CIA and zero trust through cryptography, OWASP, SOC operations, and incident response.',
            'module_title' => 'Cybersecurity & Information Assurance',
            'module_description' => 'Twelve lessons covering security principles, threat actors, cryptography, identity, network defense, vulnerability management, incident response, and governance.',
            'learner_badge_name' => 'Cybersecurity Fundamentals Specialist',
            'learner_badge_description' => 'Completed all 12 lessons in Cybersecurity & Information Assurance Fundamentals.',
        ];
    }

    public function categories(): array
    {
        return [
            [
                'name' => 'Security Foundations',
                'slug' => 'security-foundations',
                'description' => 'Principles, identity, access, and trust models.',
                'sort_order' => 1,
            ],
            [
                'name' => 'Threats & Defense',
                'slug' => 'threat-defense',
                'description' => 'Threat actors, social engineering, cryptography, and network controls.',
                'sort_order' => 2,
            ],
            [
                'name' => 'Security Operations',
                'slug' => 'security-operations',
                'description' => 'Vulnerability management, detection, and incident response.',
                'sort_order' => 3,
            ],
            [
                'name' => 'Governance & Risk',
                'slug' => 'governance-risk',
                'description' => 'Risk, compliance, privacy, continuity, and ethics.',
                'sort_order' => 4,
            ],
        ];
    }

    public function topics(): array
    {
        return [
            $this->topic(
                slug: 'security-principles-and-zero-trust',
                title: 'Security Principles & Zero Trust',
                lessonTitle: 'Core Security Principles: CIA, AAA, and Zero Trust',
                description: 'The mental models behind every control you will meet.',
                subject: 'Cybersecurity',
                category: 'security-foundations',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Security starts with what you are protecting',
                introParagraph: 'Before tools and frameworks, security is a set of properties and trade-offs. The CIA triad defines what good looks like; AAA defines how access is controlled; zero trust defines how much you should assume.',
                imageSrc: '/images/lessons/cybersecurity/security-principles.svg',
                imageAlt: 'Diagram of confidentiality, integrity, availability, AAA, and zero-trust principles',
                imageCaption: 'Technical controls exist to preserve a small set of security properties.',
                sections: [
                    [
                        'heading' => 'The CIA triad',
                        'body' => 'Confidentiality keeps data from unauthorised readers. Integrity keeps it accurate and complete. Availability keeps it reachable when needed. Controls often trade one against another: aggressive encryption and access checks can hurt availability, while broad access improves convenience and hurts confidentiality. Name the property you are protecting before choosing a control.',
                    ],
                    [
                        'heading' => 'AAA and least privilege',
                        'body' => 'Authentication proves identity; authorization decides what that identity may do; accounting records what happened. Least privilege grants only the access required for a task, separation of duties prevents one person from controlling an entire critical process, and defense in depth layers independent controls so one failure is not fatal.',
                    ],
                    [
                        'heading' => 'Zero trust',
                        'body' => 'Zero trust verifies every request explicitly, grants least privilege, and assumes breach. Identity and device posture matter more than network location. It is an architecture and operating model, not a single product. Start with strong authentication, inventory, segmentation, and telemetry, then tighten policy incrementally.',
                    ],
                ],
                callout: 'Availability is part of security; a system that is down is not secure.',
                objectives: ['Apply the CIA triad to a security requirement', 'Distinguish authentication, authorization, and accounting', 'Explain the principles of zero trust'],
                takeaways: ['Security properties guide control selection and trade-offs.', 'Least privilege and separation of duties limit blast radius.', 'Zero trust replaces implicit location-based trust with verification.'],
                basicPairs: [
                    ['Which property ensures data has not been altered?', 'Integrity.'],
                    ['What is the difference between authentication and authorization?', 'Authentication proves who you are; authorization decides what you may access.'],
                    ['What does least privilege mean?', 'Granting the minimum access necessary for a task, for the shortest time needed.'],
                    ['What is defense in depth?', 'Layering independent controls so a failure in one does not remove all protection.'],
                ],
                mcq: [
                    'front' => 'Which security property ensures data has not been altered?',
                    'correct' => 'Integrity',
                    'distractors' => ['Confidentiality', 'Availability'],
                    'explanation' => 'Integrity protects data from unauthorized modification.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the assets before you pick a control', '1,000 accounts with 40 admins → 40 paths to full access', 'Least privilege shrinks both numbers'],
                    steps: [
                        'List the assets and their value.',
                        'Name the threat each control stops.',
                        'Give each account the least access it needs.',
                        'Verify every request instead of trusting the network.',
                    ],
                    pair: [
                        'avoid' => 'A flat network where every host trusts every other.',
                        'prefer' => 'A policy that checks each request against identity.',
                    ],
                    tip: 'Integrity is the principle most often forgotten when a backup is untested.',
                    glossary: [
                        'CIA triad' => 'Confidentiality, integrity, and availability.',
                        'Zero trust' => 'A model that checks each request and grants no trust from location.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'threat-actors-and-malware',
                title: 'Threat Actors & Malware',
                lessonTitle: 'Threat Actors, Attack Vectors, and Malware Families',
                description: 'Understand who attacks, how they get in, and what they leave behind.',
                subject: 'Cybersecurity',
                category: 'threat-defense',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Know the adversary before choosing the control',
                introParagraph: 'A script kiddie and a nation-state actor require different defenses. Threat modelling starts with who would attack you, what they want, and which path gives them the best return.',
                imageSrc: '/images/lessons/cybersecurity/threat-actors-malware.svg',
                imageAlt: 'Diagram of threat actor types, attack vectors, and malware categories',
                imageCaption: 'Actors, vectors, and payloads form a chain that controls can interrupt at several points.',
                sections: [
                    [
                        'heading' => 'Threat actor types and motivation',
                        'body' => 'Cybercriminals seek money; insiders may seek money, revenge, or convenience; hacktivists seek attention or ideology; nation-state actors pursue intelligence or disruption. Capability, persistence, and stealth vary widely. Match controls to the realistic threat model, not the most dramatic headline.',
                    ],
                    [
                        'heading' => 'Attack vectors and the kill chain',
                        'body' => 'Common initial access paths include phishing, exposed services, stolen credentials, vulnerable dependencies, and supply-chain compromise. The kill chain describes progression: reconnaissance, weaponisation, delivery, exploitation, installation, command and control, and actions on objective. Detection can interrupt any stage, so breadth matters.',
                    ],
                    [
                        'heading' => 'Malware families',
                        'body' => 'Viruses attach to files; worms self-propagate; trojans disguise themselves; ransomware encrypts and extorts; spyware and infostealers collect data; rootkits hide persistence. Behaviour matters more than labels, because attackers reuse techniques across families. Endpoint detection focuses on process behaviour, persistence mechanisms, and network callbacks.',
                    ],
                ],
                callout: 'Ransomware is a business model; backups are only one part of the response.',
                objectives: ['Compare threat actor types and motivations', 'Trace common attack vectors through the kill chain', 'Distinguish malware families by behaviour'],
                takeaways: ['Threat modelling should reflect realistic actors and assets.', 'Initial access usually exploits people, exposure, or credentials.', 'Behaviour-based detection catches variants that signatures miss.'],
                basicPairs: [
                    ['Which malware self-propagates without user action?', 'A worm, which spreads across networks by exploiting reachable services.'],
                    ['What is the purpose of a trojan?', 'To appear legitimate while performing malicious actions, often to gain initial access or persistence.'],
                    ['What does command and control mean?', 'The channel attackers use to send instructions to compromised systems and receive data.'],
                    ['Why is behaviour-based detection useful?', 'It can detect malicious actions even when the specific malware family or signature is new.'],
                ],
                mcq: [
                    'front' => 'Which malware self-propagates without user action?',
                    'correct' => 'Worm',
                    'distractors' => ['Trojan', 'Rootkit'],
                    'explanation' => 'Worms spread automatically by exploiting network-reachable services.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the reach of one compromised account', 'One leaked user credential → the access of that account', 'One leaked admin credential → the whole environment'],
                    steps: [
                        'Name the actor and what they want.',
                        'Map the path from the entry point to the asset.',
                        'Check which control breaks each step.',
                        'Record the detection you would expect to fire.',
                    ],
                    pair: [
                        'avoid' => 'A threat model that stops at the perimeter.',
                        'prefer' => 'A model that follows data and identity across every layer.',
                    ],
                    tip: 'A worm spreads without a user; a trojan needs someone to run it.',
                    glossary: [
                        'Attack vector' => 'The path an attacker uses to reach a target.',
                        'Worm' => 'Malware that spreads by itself across reachable services.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'social-engineering-defense',
                title: 'Social Engineering & Phishing',
                lessonTitle: 'Social Engineering, Phishing, and Business Email Compromise',
                description: 'Defend the human layer with process, not just awareness posters.',
                subject: 'Cybersecurity',
                category: 'threat-defense',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Attackers target trust, not just software',
                introParagraph: 'Social engineering manipulates people into bypassing controls. The most effective defenses combine technical barriers with processes that make verification easy and normal.',
                imageSrc: '/images/lessons/cybersecurity/social-engineering.svg',
                imageAlt: 'Diagram of phishing channels, pretexting, MFA fatigue, and verification controls',
                imageCaption: 'Technical controls and simple verification processes outperform awareness training alone.',
                sections: [
                    [
                        'heading' => 'Why social engineering works',
                        'body' => 'Pretexting builds a believable story using authority, urgency, familiarity, or fear. Attackers research org charts, vendors, and public projects so the request sounds routine. A request that pressures you to skip verification is itself evidence that verification matters.',
                    ],
                    [
                        'heading' => 'Phishing variants',
                        'body' => 'Mass phishing casts a wide net; spear phishing targets a specific person; whaling targets executives. Vishing uses voice calls and smishing uses SMS. Business email compromise takes over or spoofs a trusted mailbox and requests payments or data. MFA fatigue pushes repeated prompts until a user approves one.',
                    ],
                    [
                        'heading' => 'Controls that actually help',
                        'body' => 'Deploy phishing-resistant MFA such as passkeys or hardware keys. Use callback verification for payment and credential changes, with a known number rather than one from the message. Give staff a one-click reporting path. Run realistic simulations, measure reporting rather than just clicks, and act on the reports.',
                    ],
                ],
                callout: 'A sense of urgency is a red flag, not a reason to skip verification.',
                objectives: ['Recognise common social-engineering techniques', 'Distinguish phishing, spear phishing, and BEC', 'Design verification and reporting controls that reduce risk'],
                takeaways: ['Social engineering exploits normal human helpfulness and urgency.', 'Phishing-resistant MFA defeats credential relays better than codes.', 'Verified callbacks and reporting paths turn users into sensors.'],
                basicPairs: [
                    ['Which control most reduces the impact of a stolen password?', 'Phishing-resistant MFA, because a password alone cannot complete authentication.'],
                    ['What is business email compromise?', 'An attack that compromises or impersonates a trusted mailbox to request payments, data, or changes.'],
                    ['What is MFA fatigue?', 'Repeated authentication prompts designed to make a user approve a fraudulent login out of annoyance or confusion.'],
                    ['Why use a known callback number for payment changes?', 'It verifies the request through a channel the attacker does not control.'],
                ],
                mcq: [
                    'front' => 'Which control most reduces the impact of a stolen password?',
                    'correct' => 'Phishing-resistant MFA',
                    'distractors' => ['Longer password complexity rules', 'Annual awareness slides'],
                    'explanation' => 'Phishing-resistant factors cannot be relayed by a fake login page to complete authentication.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the people who can approve a payment', '50 staff in one mail domain → 50 targets for one campaign', 'Two approvals per payment → two people to trick'],
                    steps: [
                        'Train people to check the sender address.',
                        'Require a second channel for money or secrets.',
                        'Report every suspicious message, even when unsure.',
                        'Test with a harmless campaign and review the clicks.',
                    ],
                    pair: [
                        'avoid' => 'A payment approved from one email reply.',
                        'prefer' => 'A payment approved by a second channel and a named person.',
                    ],
                    tip: 'Urgency is the main tool of a phishing message; slow the request down.',
                    glossary: [
                        'Phishing' => 'A message that pretends to be trusted to steal access or data.',
                        'MFA' => 'A second factor that a stolen password cannot replace.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'applied-cryptography-and-pki',
                title: 'Applied Cryptography & PKI',
                lessonTitle: 'Applied Cryptography: Encryption, Hashing, Signatures, and PKI',
                description: 'Use cryptography correctly without inventing your own.',
                subject: 'Cybersecurity',
                category: 'threat-defense',
                estimatedMinutes: 36,
                lessonMinutes: 22,
                introHeading: 'Cryptography is a toolbox, not a magic wand',
                introParagraph: 'Encryption, hashing, signatures, and certificates solve different problems. Using the wrong primitive, or the right one incorrectly, can create a false sense of security.',
                imageSrc: '/images/lessons/cybersecurity/applied-cryptography-pki.svg',
                imageAlt: 'Diagram comparing symmetric encryption, asymmetric keys, hashing, signatures, and certificate chains',
                imageCaption: 'Each cryptographic primitive provides a specific guarantee.',
                sections: [
                    [
                        'heading' => 'Symmetric and asymmetric encryption',
                        'body' => 'Symmetric encryption uses one shared key and is fast; AES-GCM provides confidentiality and integrity. Asymmetric encryption uses a public and private key pair and solves key distribution, but it is slower. TLS combines both: asymmetric key exchange authenticates and establishes a shared secret, then symmetric encryption protects the session.',
                    ],
                    [
                        'heading' => 'Hashing and digital signatures',
                        'body' => 'A cryptographic hash maps data to a fixed-length digest and should be collision-resistant. Hashes verify integrity; they do not encrypt. Password storage needs a slow, salted password hash such as Argon2id or bcrypt, never a fast digest like SHA-256. A digital signature uses a private key to prove origin and integrity.',
                    ],
                    [
                        'heading' => 'PKI and TLS',
                        'body' => 'A certificate binds a public key to an identity and is signed by a certificate authority. Browsers validate the chain, hostname, validity dates, and revocation. Private keys must be protected and rotated. TLS configuration should disable obsolete protocols and weak ciphers, but a valid certificate says nothing about whether the site is trustworthy.',
                    ],
                ],
                callout: 'Encryption protects confidentiality; it does not prove who sent the message.',
                objectives: ['Choose symmetric, asymmetric, hashing, or signing primitives for a goal', 'Explain how TLS combines key exchange and symmetric encryption', 'Describe certificate validation and common PKI failures'],
                takeaways: ['Use symmetric encryption for bulk data and signatures for origin and integrity.', 'Password hashing must be slow, salted, and purpose-built.', 'PKI binds identities to keys, but trust depends on validation and key protection.'],
                basicPairs: [
                    ['Which algorithm is appropriate for password storage?', 'Argon2id or bcrypt — slow, salted, memory-hard or iteration-based password hashes.'],
                    ['What does a digital signature prove?', 'That the holder of the private key signed the data and that the data has not changed.'],
                    ['What does TLS use asymmetric cryptography for?', 'Authenticating the server and establishing a shared secret; bulk data is then protected symmetrically.'],
                    ['What is a certificate chain?', 'A sequence of certificates from the server certificate through intermediates to a trusted root authority.'],
                ],
                mcq: [
                    'front' => 'Which algorithm is appropriate for password storage?',
                    'correct' => 'Argon2id',
                    'distractors' => ['AES-256', 'SHA-256'],
                    'explanation' => 'Password storage requires a slow, salted password-hashing function such as Argon2id or bcrypt.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the keys before you design', 'One key per service → 1 key to rotate, not 1 shared key', 'A 90-day schedule → 4 rotations a year'],
                    steps: [
                        'Choose symmetric or asymmetric by the use.',
                        'Store keys outside the code and the image.',
                        'Rotate on a fixed schedule and after a leak.',
                        'Check the certificate chain and its expiry.',
                    ],
                    pair: [
                        'avoid' => 'A password hashed with a fast general-purpose hash.',
                        'prefer' => 'A slow, salted password hash such as Argon2id or bcrypt.',
                    ],
                    tip: 'Encryption hides data; a hash only proves it has not changed.',
                    glossary: [
                        'Asymmetric key' => 'A key pair where one key encrypts and the other decrypts.',
                        'PKI' => 'The certificates and authorities that bind a key to an identity.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'identity-and-access-management',
                title: 'Identity & Access Management',
                lessonTitle: 'Authentication, Authorization, and Identity Lifecycle',
                description: 'Make identity the control plane for access.',
                subject: 'Cybersecurity',
                category: 'security-foundations',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Identity is the new perimeter',
                introParagraph: 'Most modern attacks use valid credentials rather than breaking encryption. Strong identity controls, least privilege, and fast deprovisioning reduce both initial access and lateral movement.',
                imageSrc: '/images/lessons/cybersecurity/identity-access-management.svg',
                imageAlt: 'Diagram of authentication factors, RBAC and ABAC authorization, SSO, and identity lifecycle',
                imageCaption: 'Authentication establishes identity; authorization and lifecycle determine what it can do.',
                sections: [
                    [
                        'heading' => 'Authentication factors and MFA',
                        'body' => 'Factors are something you know, something you have, and something you are. MFA combines different factor types; two passwords are not MFA. SMS codes are better than nothing but vulnerable to interception and SIM swaps. Passkeys and hardware security keys resist phishing because they are bound to the origin.',
                    ],
                    [
                        'heading' => 'Authorization models',
                        'body' => 'Role-based access control assigns permissions to roles and roles to users. Attribute-based access control evaluates attributes such as department, device, and time. Relationship-based access control models access through graph relationships. Whichever model you use, enforce least privilege and review entitlements regularly.',
                    ],
                    [
                        'heading' => 'Identity lifecycle and federation',
                        'body' => 'Joiners, movers, and leavers need timely provisioning and deprovisioning; stale accounts are a common entry point. SSO centralises authentication, while OAuth2 delegates authorization and OIDC adds an identity layer with an ID token. Service accounts need owners, scoped permissions, and rotation just like human accounts.',
                    ],
                ],
                callout: 'Authentication answers who; authorization answers what; neither is permanent.',
                objectives: ['Distinguish authentication factors and MFA strength', 'Compare RBAC, ABAC, and relationship-based authorization', 'Apply joiner-mover-leaver controls and federation safely'],
                takeaways: ['Phishing-resistant MFA is materially stronger than codes.', 'Authorization should be least privilege and regularly reviewed.', 'Deprovisioning speed is a security control, not an HR detail.'],
                basicPairs: [
                    ['What does OIDC add to OAuth2?', 'An identity layer that issues an ID token containing authenticated user claims.'],
                    ['Why is SMS MFA weaker than a passkey?', 'SMS codes can be intercepted or stolen through SIM swaps, while passkeys are origin-bound and phishing-resistant.'],
                    ['What is the principle of least privilege in IAM?', 'Granting only the permissions required for the task, ideally just in time and with an expiry.'],
                    ['Why are orphaned service accounts dangerous?', 'They often retain broad credentials and are not monitored like human accounts.'],
                ],
                mcq: [
                    'front' => 'What does OIDC add to OAuth2?',
                    'correct' => 'An identity layer with an ID token',
                    'distractors' => ['Database encryption', 'Network segmentation'],
                    'explanation' => 'OpenID Connect standardises authentication on top of OAuth2 authorization.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the accounts before you review', '1,000 accounts with 60 dormant → 60 unused ways in', 'One shared admin account → no attribution'],
                    steps: [
                        'Give each person a named account.',
                        'Grant roles, not individual permissions.',
                        'Review access on a fixed cycle.',
                        'Remove access the same day a person leaves.',
                    ],
                    pair: [
                        'avoid' => 'One shared admin login used by the whole team.',
                        'prefer' => 'A named admin account per person with a reviewed role.',
                    ],
                    tip: 'The joiner, mover, and leaver steps fail most often at the leaver.',
                    glossary: [
                        'Least privilege' => 'Granting only the access the task needs.',
                        'SSO' => 'One login that grants access to many applications.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'network-security-and-segmentation',
                title: 'Network Security & Segmentation',
                lessonTitle: 'Network Security Controls: Firewalls, IDS/IPS, and Segmentation',
                description: 'Reduce lateral movement and detect what gets through.',
                subject: 'Cybersecurity',
                category: 'threat-defense',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Assume something will get inside',
                introParagraph: 'Perimeter controls stop many attacks, but determined adversaries find a way in. Segmentation, monitoring, and egress control limit how far they can move once they arrive.',
                imageSrc: '/images/lessons/cybersecurity/network-segmentation.svg',
                imageAlt: 'Diagram of firewall zones, IDS and IPS placement, DMZ, and microsegmentation',
                imageCaption: 'Layered network controls reduce both initial access and lateral movement.',
                sections: [
                    [
                        'heading' => 'Perimeter and internal controls',
                        'body' => 'Firewalls enforce connection policy, web application firewalls inspect HTTP traffic, and forward or reverse proxies broker access. Network access control decides which devices may join. These controls are most effective when rules are specific, reviewed, and aligned with the services they protect.',
                    ],
                    [
                        'heading' => 'Detection with IDS and IPS',
                        'body' => 'An intrusion detection system alerts on suspicious traffic; an intrusion prevention system can block it inline. Signature detection catches known patterns; anomaly detection can surface unusual behaviour but produces more false positives. Place sensors where they can see north-south and east-west traffic, and keep signatures and logic current.',
                    ],
                    [
                        'heading' => 'Segmentation and DMZ design',
                        'body' => 'Separate user, server, management, and guest networks. Put public-facing services in a DMZ with tightly controlled paths to internal data. Microsegmentation applies workload-level policy so one compromised host cannot reach everything. Egress filtering blocks command-and-control callbacks and data exfiltration.',
                    ],
                ],
                callout: 'Most breaches move laterally; segmentation turns one credential into one room.',
                objectives: ['Compare firewall, WAF, IDS, and IPS roles', 'Design segmentation and DMZ boundaries', 'Explain how egress filtering limits exfiltration'],
                takeaways: ['Detection and prevention solve different parts of the problem.', 'Segmentation limits lateral movement after compromise.', 'Outbound traffic policy is as important as inbound policy.'],
                basicPairs: [
                    ['What is the primary goal of network segmentation?', 'Limiting lateral movement so a compromised host cannot reach unrelated systems.'],
                    ['What is the difference between IDS and IPS?', 'An IDS detects and alerts; an IPS sits inline and can block traffic.'],
                    ['Why place public services in a DMZ?', 'To isolate internet-facing systems from internal data and limit the impact of a compromise.'],
                    ['Why filter egress traffic?', 'To block command-and-control callbacks and make data exfiltration harder.'],
                ],
                mcq: [
                    'front' => 'What is the primary goal of network segmentation?',
                    'correct' => 'Limiting lateral movement after a compromise',
                    'distractors' => ['Increasing internet bandwidth', 'Replacing authentication'],
                    'explanation' => 'Segmentation constrains which systems can talk to each other, reducing blast radius.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the reachable hosts before you segment', 'One subnet with 500 hosts → 500 reachable from one breach', '5 segments → one fifth of that reach'],
                    steps: [
                        'Draw the flows each system needs.',
                        'Deny by default and allow each flow.',
                        'Log the traffic at the segment edge.',
                        'Test from one segment to another.',
                    ],
                    pair: [
                        'avoid' => 'A rule that trusts every host inside the network.',
                        'prefer' => 'A rule that allows one host and one port.',
                    ],
                    tip: 'Segmentation limits the blast radius; it does not stop the first breach.',
                    glossary: [
                        'IDS' => 'A system that watches traffic and reports suspicious patterns.',
                        'Blast radius' => 'Everything an attacker can reach after one compromise.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'owasp-top-ten-web-security',
                title: 'OWASP Top 10 in Practice',
                lessonTitle: 'Web Application Security: The OWASP Top 10',
                description: 'Recognise the vulnerabilities that dominate real applications.',
                subject: 'Cybersecurity',
                category: 'threat-defense',
                estimatedMinutes: 36,
                lessonMinutes: 22,
                introHeading: 'Most web breaches exploit familiar mistakes',
                introParagraph: 'The OWASP Top 10 is not a complete threat list, but it captures recurring failure patterns: broken access control, injection, misconfiguration, and trusting client input.',
                imageSrc: '/images/lessons/cybersecurity/owasp-top-ten.svg',
                imageAlt: 'Diagram of access control, injection, XSS, SSRF, and secure configuration',
                imageCaption: 'Server-side authorization and output encoding stop whole classes of attack.',
                sections: [
                    [
                        'heading' => 'Access control and injection',
                        'body' => 'Broken access control lets a user act outside their permissions, often through an object identifier they can change. Enforce authorization on every request, not just in the UI. Injection occurs when untrusted input becomes code or query structure; parameterised queries, safe APIs, and allowlists are the durable fixes.',
                    ],
                    [
                        'heading' => 'Client-side and server-side trust',
                        'body' => 'Cross-site scripting executes attacker-controlled script in another user\'s browser; context-aware output encoding and a restrictive Content Security Policy reduce it. Cross-site request forgery abuses ambient credentials, so use SameSite cookies and anti-CSRF tokens. Server-side request forgery tricks the server into fetching internal resources; validate destinations and restrict outbound access.',
                    ],
                    [
                        'heading' => 'Misconfiguration, dependencies, and logging',
                        'body' => 'Default credentials, exposed storage, verbose errors, and missing security headers are common misconfigurations. Vulnerable and outdated dependencies create known exploit paths, so inventory and patch them. Insufficient logging hides attacks; log security-relevant events without recording secrets or unnecessary personal data.',
                    ],
                ],
                callout: 'Validate on the server; encode on output; authorize on every request.',
                objectives: ['Identify common OWASP Top 10 vulnerability classes', 'Explain injection and XSS defenses', 'Harden configuration, dependencies, and logging'],
                takeaways: ['Never trust client-side authorization.', 'Parameterised queries and output encoding are structural defenses.', 'Dependency and configuration hygiene prevent known exploitation.'],
                basicPairs: [
                    ['Which vulnerability lets an attacker make the server fetch an internal URL?', 'Server-side request forgery (SSRF).'],
                    ['What is the durable fix for SQL injection?', 'Parameterised queries with bound values, plus least-privilege database accounts.'],
                    ['How does output encoding reduce XSS?', 'It converts untrusted characters into inert text for the specific output context.'],
                    ['Why is hiding an admin link not access control?', 'The endpoint is still reachable directly; authorization must be enforced server-side on every request.'],
                ],
                mcq: [
                    'front' => 'Which vulnerability lets an attacker make the server fetch an internal URL?',
                    'correct' => 'Server-side request forgery (SSRF)',
                    'distractors' => ['Cross-site scripting (XSS)', 'SQL injection'],
                    'explanation' => 'SSRF abuses server-side requests to reach internal services the attacker cannot access directly.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the inputs before you test', '10 public forms → at least 10 injection points', 'One unfiltered input can reach the database'],
                    steps: [
                        'List every input the application accepts.',
                        'Encode output for the context that renders it.',
                        'Bind query parameters instead of joining text.',
                        'Test each input with a harmless payload.',
                    ],
                    pair: [
                        'avoid' => 'Input filtered by a blocklist of known bad strings.',
                        'prefer' => 'Output encoded and queries parameterised.',
                    ],
                    tip: 'Encode on output; filtering input alone misses many attack forms.',
                    glossary: [
                        'XSS' => 'Script from untrusted input that runs in another user browser.',
                        'CSRF' => 'A request a browser sends with the user existing session.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'vulnerability-management',
                title: 'Vulnerability Management',
                lessonTitle: 'Vulnerability Scanning, CVSS, and Risk-Based Patching',
                description: 'Turn a scanner report into a defensible remediation plan.',
                subject: 'Cybersecurity',
                category: 'security-operations',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'A scanner finds candidates, not priorities',
                introParagraph: 'Vulnerability management is a continuous cycle: know your assets, find weaknesses, understand exposure, fix what matters, and verify the fix. Raw finding counts are not a risk measure.',
                imageSrc: '/images/lessons/cybersecurity/vulnerability-management.svg',
                imageAlt: 'Diagram of asset inventory, scanning, CVSS and EPSS prioritisation, and remediation',
                imageCaption: 'Severity alone is not risk; exposure and exploitability decide urgency.',
                sections: [
                    [
                        'heading' => 'Discovery and inventory',
                        'body' => 'You cannot patch what you do not know exists. Maintain an asset inventory with owners, versions, and exposure. Authenticated scans see more than unauthenticated ones. Cover cloud accounts, containers, dependencies, and remote endpoints, not just the data centre.',
                    ],
                    [
                        'heading' => 'Scoring and prioritisation',
                        'body' => 'CVSS describes base severity, with temporal and environmental modifiers. EPSS estimates the probability of exploitation in the near term, and the CISA KEV catalog lists vulnerabilities exploited in the wild. Combine severity with internet exposure, business criticality, and available mitigations instead of sorting by CVSS alone.',
                    ],
                    [
                        'heading' => 'Remediation workflow',
                        'body' => 'Set service-level targets by risk tier, assign owners, and track exceptions with expiry dates. Compensating controls such as segmentation or virtual patching can reduce risk while a fix is scheduled. Rescan to verify remediation; a closed ticket is not evidence that the vulnerability is gone.',
                    ],
                ],
                callout: 'CVSS measures severity, not your risk; exposure and exploitability decide urgency.',
                objectives: ['Run an asset-aware vulnerability management cycle', 'Interpret CVSS, EPSS, and KEV together', 'Prioritise and verify remediation with compensating controls'],
                takeaways: ['Asset coverage determines the value of scanning.', 'Exploitability and exposure refine severity into risk.', 'Verification closes the loop; tickets alone do not.'],
                basicPairs: [
                    ['Which metric estimates the likelihood a vulnerability will be exploited in the wild?', 'EPSS, the Exploit Prediction Scoring System.'],
                    ['What does CVSS measure?', 'The severity of a vulnerability based on its characteristics, not the specific risk to your environment.'],
                    ['What is the CISA KEV catalog?', 'A list of vulnerabilities known to be exploited in the wild, useful for prioritisation.'],
                    ['Why are authenticated scans more useful?', 'They can inspect installed packages and configuration, finding issues that unauthenticated scans cannot see.'],
                ],
                mcq: [
                    'front' => 'Which metric estimates the likelihood a vulnerability will be exploited in the wild?',
                    'correct' => 'EPSS',
                    'distractors' => ['CVSS base score', 'CVE ID'],
                    'explanation' => 'EPSS predicts exploitation probability; CVSS describes severity.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the findings before you patch', '10,000 hosts with 500 findings → 500 fixes to triage', 'A CVSS 9 finding on an internal host may wait'],
                    steps: [
                        'Scan on a fixed schedule and after every release.',
                        'Rank findings by severity and exposure.',
                        'Patch the exposed and critical items first.',
                        'Confirm the fix with a rescan.',
                    ],
                    pair: [
                        'avoid' => 'A patch plan sorted by CVSS score alone.',
                        'prefer' => 'A plan sorted by reachability and business impact.',
                    ],
                    tip: 'A severity score says how bad a flaw is, not how likely someone will use it.',
                    glossary: [
                        'CVSS' => 'A score for the severity of a vulnerability.',
                        'Exposure' => 'How easily an attacker can reach the affected system.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'security-operations-and-siem',
                title: 'SOC, SIEM & Threat Hunting',
                lessonTitle: 'Security Operations: SIEM, Detection, and Threat Hunting',
                description: 'Build detection that produces signal instead of fatigue.',
                subject: 'Cybersecurity',
                category: 'security-operations',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Detection is an engineering discipline',
                introParagraph: 'A security operations centre turns telemetry into decisions. The hard parts are coverage, context, and tuning, not buying another dashboard.',
                imageSrc: '/images/lessons/cybersecurity/soc-siem-hunting.svg',
                imageAlt: 'Diagram of log sources, SIEM correlation, ATT&CK mapping, and analyst triage',
                imageCaption: 'Good detection starts with complete telemetry and ends with an investigated alert.',
                sections: [
                    [
                        'heading' => 'Log sources and centralisation',
                        'body' => 'Collect identity, endpoint, network, cloud, and application logs into a central platform. Normalise timestamps and fields so correlation works. Time synchronisation is foundational: without reliable clocks, event ordering and forensics are unreliable. Protect log integrity and retention according to policy.',
                    ],
                    [
                        'heading' => 'SIEM correlation and detection engineering',
                        'body' => 'A SIEM correlates events across sources using rules, thresholds, and enrichment. Map detections to MITRE ATT&CK techniques to see coverage gaps. Tune rules to the environment; a detection that fires constantly is either broken or ignored. Version detections like code and test them against known-good and known-bad data.',
                    ],
                    [
                        'heading' => 'Alert triage and threat hunting',
                        'body' => 'Triage validates the alert, gathers context, and decides whether it is a true positive. Runbooks make response consistent. Threat hunting starts from a hypothesis about attacker behaviour, not from an alert, and uses telemetry to prove or disprove it. Feed hunting findings back into detection rules.',
                    ],
                ],
                callout: 'An alert nobody investigates is just expensive logging.',
                objectives: ['Identify the telemetry needed for effective detection', 'Write and tune SIEM correlation rules', 'Conduct hypothesis-driven threat hunts'],
                takeaways: ['Coverage and context matter more than alert volume.', 'ATT&CK mapping exposes detection gaps.', 'Every investigated alert should improve a rule or a runbook.'],
                basicPairs: [
                    ['What does MITRE ATT&CK provide?', 'A knowledge base of adversary tactics and techniques used to map detection coverage.'],
                    ['Why is time synchronisation critical for a SIEM?', 'Event correlation and forensic timelines depend on consistent timestamps across sources.'],
                    ['What makes a detection rule effective?', 'It identifies meaningful behaviour with enough context to investigate and few enough false positives to act on.'],
                    ['What is threat hunting?', 'A proactive, hypothesis-driven search for attacker activity that existing alerts may have missed.'],
                ],
                mcq: [
                    'front' => 'What does MITRE ATT&CK provide?',
                    'correct' => 'A knowledge base of adversary tactics and techniques',
                    'distractors' => ['A patch management database', 'A firewall rule set for perimeter filtering'],
                    'explanation' => 'ATT&CK maps adversary behaviour and is used to assess detection coverage.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the log volume before you collect', '1,000 hosts at 500 MB a day → 500 GB a day', 'A 30-day retention → 15 TB to store'],
                    steps: [
                        'List the events that must be detected.',
                        'Collect logs from every layer into one place.',
                        'Write one rule per behaviour and test it.',
                        'Review the alerts every week for noise.',
                    ],
                    pair: [
                        'avoid' => 'A SIEM filled with every log and no tuned rule.',
                        'prefer' => 'A small set of tested detections with known owners.',
                    ],
                    tip: 'An alert nobody actions is noise; give every rule an owner.',
                    glossary: [
                        'SIEM' => 'A system that collects logs and matches them to rules.',
                        'Detection rule' => 'A condition that raises an alert when a pattern appears.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'incident-response-lifecycle',
                title: 'Incident Response Lifecycle',
                lessonTitle: 'Incident Response: Prepare, Contain, Eradicate, Recover',
                description: 'Respond in a repeatable order under pressure.',
                subject: 'Cybersecurity',
                category: 'security-operations',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Plans beat improvisation',
                introParagraph: 'An incident is a confirmed or suspected violation of security policy. The response lifecycle gives the team a shared sequence so containment does not destroy evidence and recovery does not reintroduce the attacker.',
                imageSrc: '/images/lessons/cybersecurity/incident-response.svg',
                imageAlt: 'Diagram of the incident response lifecycle from preparation through lessons learned',
                imageCaption: 'Contain first, but preserve the evidence you will need to understand scope.',
                sections: [
                    [
                        'heading' => 'Preparation and detection',
                        'body' => 'Define severity levels, roles, escalation paths, and communication channels before an incident. Maintain contact lists that do not depend on the compromised systems. Detection should include user reports as well as tooling. Record the timeline from the first signal; memory and log retention fade quickly.',
                    ],
                    [
                        'heading' => 'Containment and eradication',
                        'body' => 'Short-term containment isolates affected systems without destroying evidence. Long-term containment restores a controlled operating state while the root cause is addressed. Eradication removes malware, closes the entry path, and rotates credentials. Scope matters: assume the first host found is not the only one.',
                    ],
                    [
                        'heading' => 'Recovery and lessons learned',
                        'body' => 'Restore from known-good backups, verify integrity, and monitor closely for recurrence. Notify regulators, customers, or partners according to legal and contractual obligations. Hold a blameless post-incident review that identifies control gaps and assigns owners and dates.',
                    ],
                ],
                callout: 'Do not wipe the evidence before you know the scope.',
                objectives: ['Describe the phases of incident response', 'Contain an incident without destroying evidence', 'Run a post-incident review that produces fixes'],
                takeaways: ['Preparation determines how well the team performs under pressure.', 'Containment and evidence preservation are not mutually exclusive.', 'Recovery is complete only when the entry path is closed and monitored.'],
                basicPairs: [
                    ['What is the first priority after detecting active ransomware?', 'Contain the spread while preserving evidence and protecting critical services.'],
                    ['What is the difference between eradication and recovery?', 'Eradication removes the cause and attacker presence; recovery restores safe operations and verifies integrity.'],
                    ['Why hold a blameless post-incident review?', 'To surface systemic causes and improve controls without discouraging honest reporting.'],
                    ['When should legal or regulatory notification start?', 'As soon as the incident may trigger a legal, contractual, or privacy obligation; do not wait for full technical certainty.'],
                ],
                mcq: [
                    'front' => 'What is the first priority after detecting active ransomware?',
                    'correct' => 'Contain the spread while preserving evidence',
                    'distractors' => ['Rebuild every server immediately', 'Delete encrypted files to stop the spread'],
                    'explanation' => 'Containment limits damage while preserving the evidence needed to understand scope and recover safely.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the containment time before an incident', '1 hour to contain → a small blast radius', '1 day to contain → a much larger one'],
                    steps: [
                        'Write the plan and the call tree before you need them.',
                        'Contain first and preserve the evidence.',
                        'Remove the cause and rebuild from a known state.',
                        'Write the review while the facts are fresh.',
                    ],
                    pair: [
                        'avoid' => 'Erasing the machine before the evidence is copied.',
                        'prefer' => 'Evidence copied, then the host rebuilt.',
                    ],
                    tip: 'Containment without evidence makes the review a guess.',
                    glossary: [
                        'Containment' => 'Stopping the spread while keeping the system for review.',
                        'Playbook' => 'A written set of steps for one incident type.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'governance-risk-and-privacy',
                title: 'Governance, Risk & Privacy',
                lessonTitle: 'Governance, Risk, Compliance, and Data Privacy',
                description: 'Connect controls to obligations and business risk.',
                subject: 'Cybersecurity',
                category: 'governance-risk',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Security exists to manage risk',
                introParagraph: 'Governance sets direction and accountability. Risk management decides what to do about uncertainty. Compliance proves you met an external requirement. None of them is the same as being secure.',
                imageSrc: '/images/lessons/cybersecurity/governance-risk-privacy.svg',
                imageAlt: 'Diagram of risk assessment, control frameworks, privacy principles, and vendor risk',
                imageCaption: 'Controls should trace back to risk and forward to evidence.',
                sections: [
                    [
                        'heading' => 'Risk assessment',
                        'body' => 'Risk combines an asset, a threat, a vulnerability, and the likelihood and impact of exploitation. A risk register records owner, rating, treatment, and review date. Treatments are mitigate, transfer, avoid, or accept. Accepting risk is legitimate when the decision is explicit and owned at the right level.',
                    ],
                    [
                        'heading' => 'Frameworks and standards',
                        'body' => 'ISO 27001 defines an information security management system. NIST CSF organises outcomes across govern, identify, protect, detect, respond, and recover. SOC 2 reports on controls relevant to trust services. Certification and attestation are evidence, not guarantees; scope and exceptions matter.',
                    ],
                    [
                        'heading' => 'Privacy and third parties',
                        'body' => 'Privacy principles include lawfulness, purpose limitation, data minimisation, accuracy, retention limits, and security. A data protection impact assessment identifies high-risk processing. Third-party risk management reviews vendors before onboarding and monitors them through contracts, questionnaires, and evidence of their controls.',
                    ],
                ],
                callout: 'Compliance is a floor, not a security strategy.',
                objectives: ['Build a risk register with owners and treatments', 'Map controls to common frameworks', 'Apply privacy principles and vendor risk management'],
                takeaways: ['Risk decisions need owners, rationale, and review dates.', 'Frameworks provide structure and evidence, not automatic security.', 'Data minimisation reduces both privacy risk and breach impact.'],
                basicPairs: [
                    ['What does data minimisation require?', 'Collecting only personal data that is necessary for a specified purpose, and retaining it only as long as needed.'],
                    ['What is the difference between certification and attestation?', 'Certification is independent verification against a standard; attestation is a report on controls at a point in time, often with exceptions.'],
                    ['What are the four common risk treatments?', 'Mitigate, transfer, avoid, and accept.'],
                    ['Why assess third-party vendors?', 'Their controls and incidents become your risk, especially when they process your data or connect to your systems.'],
                ],
                mcq: [
                    'front' => 'What does data minimisation require?',
                    'correct' => 'Collecting only the personal data necessary for a specified purpose',
                    'distractors' => ['Encrypting all data with one shared key', 'Deleting all logs after 24 hours regardless of audit needs'],
                    'explanation' => 'Data minimisation limits collection and retention to what the purpose requires.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the records before you store them', '1,000,000 customer records → 1,000,000 reasons to protect them', 'A 30-day retention cuts the stored set'],
                    steps: [
                        'Name the purpose for each field you collect.',
                        'Keep the data only as long as the purpose needs.',
                        'Record who approves each access.',
                        'Map each control to the rule it satisfies.',
                    ],
                    pair: [
                        'avoid' => 'A full customer export kept for convenience.',
                        'prefer' => 'The smallest data set that serves the purpose.',
                    ],
                    tip: 'Data you never collected cannot leak.',
                    glossary: [
                        'Data minimisation' => 'Collecting and keeping only what the purpose needs.',
                        'Retention' => 'How long a record is kept before it is deleted.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'business-continuity-and-ethics',
                title: 'BCP, Backups & Ethics',
                lessonTitle: 'Business Continuity, Backups, and Ethical Security Practice',
                description: 'Keep the business running and keep your conduct defensible.',
                subject: 'Cybersecurity',
                category: 'governance-risk',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Resilience is a security property',
                introParagraph: 'Availability failures and destructive attacks are business incidents, not just IT incidents. Continuity planning, tested backups, and clear ethical boundaries determine how quickly and safely an organisation recovers.',
                imageSrc: '/images/lessons/cybersecurity/business-continuity-ethics.svg',
                imageAlt: 'Diagram of business impact analysis, backup strategy, continuity exercises, and responsible disclosure',
                imageCaption: 'Recovery objectives and tested backups turn a plan into a capability.',
                sections: [
                    [
                        'heading' => 'Business impact and continuity',
                        'body' => 'A business impact analysis identifies critical services, dependencies, and tolerable downtime. Recovery time objective is the target restoration time; recovery point objective is the acceptable data loss. Continuity plans include manual workarounds, alternate sites, and communication. Tabletop exercises expose assumptions before a real outage does.',
                    ],
                    [
                        'heading' => 'Backups and resilience',
                        'body' => 'Follow the 3-2-1 rule: at least three copies, on two media types, with one offsite or isolated. Immutable backups resist ransomware deletion. Test restores on a schedule and measure whether they meet RTO and RPO. Redundancy improves availability but does not replace a recoverable backup.',
                    ],
                    [
                        'heading' => 'Ethics and responsible disclosure',
                        'body' => 'Security testing requires explicit authorisation and a defined scope. Minimise harm, protect data, and stop when you encounter something outside scope. Responsible disclosure gives the vendor a reasonable window to fix the issue before publication. Laws and professional codes apply; being technically capable does not make an action ethical or legal.',
                    ],
                ],
                callout: 'The time to discover your recovery plan is wrong is during a test, not an outage.',
                objectives: ['Define RTO and RPO from a business impact analysis', 'Design and test a resilient backup strategy', 'Apply ethical and legal boundaries to security work'],
                takeaways: ['Continuity is driven by business impact, not technology preference.', 'Backups are only reliable after a restore test.', 'Authorization and scope define ethical security testing.'],
                basicPairs: [
                    ['What does the 3-2-1 backup rule mean?', 'At least three copies of data, on two different media types, with one copy offsite or isolated.'],
                    ['What is the difference between RTO and RPO?', 'RTO is how quickly service must be restored; RPO is how much data loss is acceptable.'],
                    ['Why are immutable backups valuable against ransomware?', 'Attackers cannot encrypt or delete copies that are write-once or offline for a retention period.'],
                    ['What makes security testing ethical?', 'Explicit authorization, a defined scope, harm minimisation, and responsible disclosure.'],
                ],
                mcq: [
                    'front' => 'What does the 3-2-1 backup rule mean?',
                    'correct' => 'Three copies, two media types, one offsite or isolated',
                    'distractors' => ['Three servers, two clouds, one password', 'Three daily backups kept for two weeks'],
                    'explanation' => 'The rule reduces the chance that one failure or attack destroys every copy.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the copies before you trust a backup', '3 copies on 2 media with 1 off site → the 3-2-1 rule', '1 copy → 1 failure away from data loss'],
                    steps: [
                        'Take backups on a fixed schedule.',
                        'Keep one copy off site and one offline.',
                        'Restore a sample on a fixed cycle.',
                        'Test the plan with the people who run it.',
                    ],
                    pair: [
                        'avoid' => 'Backups kept on the same disk as the live data.',
                        'prefer' => 'One offline copy that ransomware cannot encrypt.',
                    ],
                    tip: 'An untested restore is a plan, not a control.',
                    glossary: [
                        'Business continuity' => 'Keeping the critical service running during a disruption.',
                        '3-2-1 rule' => 'Three copies, two media types, one off site.',
                    ],
                ),
            ),
        ];
    }
}
