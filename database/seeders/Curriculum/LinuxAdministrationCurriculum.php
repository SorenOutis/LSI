<?php

namespace Database\Seeders\Curriculum;

class LinuxAdministrationCurriculum extends CourseCurriculum
{
    public function course(): array
    {
        return [
            'name' => 'Linux System Administration',
            'description' => 'Operate Linux with confidence: the shell, filesystems, users, services, networking, storage, performance, and hardening.',
            'module_title' => 'Linux Operations',
            'module_description' => 'Twelve lessons covering the Linux boot process, shell, permissions, processes, services, storage, networking, scripting, troubleshooting, and security.',
            'learner_badge_name' => 'Linux Systems Administrator',
            'learner_badge_description' => 'Completed all 12 lessons in Linux System Administration.',
        ];
    }

    public function categories(): array
    {
        return [
            [
                'name' => 'Shell & Filesystem',
                'slug' => 'linux-shell',
                'description' => 'Architecture, command line, paths, and permissions.',
                'sort_order' => 1,
            ],
            [
                'name' => 'Users & Services',
                'slug' => 'linux-system',
                'description' => 'Accounts, privilege, packages, processes, and systemd.',
                'sort_order' => 2,
            ],
            [
                'name' => 'Networking & Storage',
                'slug' => 'linux-infrastructure',
                'description' => 'Interfaces, SSH, disks, LVM, and filesystems.',
                'sort_order' => 3,
            ],
            [
                'name' => 'Security & Automation',
                'slug' => 'linux-security',
                'description' => 'Scripting, scheduling, performance, hardening, and backups.',
                'sort_order' => 4,
            ],
        ];
    }

    public function topics(): array
    {
        return [
            $this->topic(
                slug: 'linux-architecture-and-distributions',
                title: 'Linux Architecture & Distributions',
                lessonTitle: 'Linux Architecture, Kernels, and Distributions',
                description: 'Understand what the kernel does and how distributions package it.',
                subject: 'Linux',
                category: 'linux-shell',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'One kernel, many distributions',
                introParagraph: 'Linux is the kernel, but a usable system is a collection of user-space tools, a package manager, and boot configuration. Knowing the layers makes distribution differences much less mysterious.',
                imageSrc: '/images/lessons/linux-administration/linux-architecture.svg',
                imageAlt: 'Diagram of hardware, kernel, system calls, user space, and distribution packaging',
                imageCaption: 'User-space programs request kernel services through system calls.',
                sections: [
                    [
                        'heading' => 'Kernel and user space',
                        'body' => 'The kernel manages CPU scheduling, memory, devices, filesystems, and networking. User-space programs cannot access hardware directly; they request services through system calls. Kernel modules extend functionality at runtime, and a monolithic kernel keeps core services in one address space for performance.',
                    ],
                    [
                        'heading' => 'Distributions and release models',
                        'body' => 'A distribution combines the kernel with libraries, package tooling, defaults, and support. Debian and Ubuntu use deb packages; Fedora and RHEL use rpm. LTS releases prioritise stability and long support, while rolling releases deliver newer packages with more churn. Choose based on support, not fashion.',
                    ],
                    [
                        'heading' => 'The boot process',
                        'body' => 'Firmware initialises hardware and hands off to a bootloader such as GRUB. The bootloader loads the kernel and an initial ramdisk, which mounts the real root filesystem. systemd then becomes PID 1 and starts units until the desired target is reached. Failures at each stage produce different symptoms.',
                    ],
                ],
                callout: 'The kernel talks to hardware; user space talks to the kernel through system calls.',
                objectives: ['Describe the kernel and user-space boundary', 'Compare distribution families and release models', 'Trace the Linux boot sequence'],
                takeaways: ['System calls are the interface between programs and the kernel.', 'Distribution choice affects packaging, support, and release cadence.', 'Boot failures can be localised to firmware, bootloader, initramfs, or systemd.'],
                basicPairs: [
                    ['Which component becomes PID 1 after boot?', 'systemd, which starts and supervises system services.'],
                    ['What is a kernel module?', 'Loadable code that adds driver or kernel functionality without rebuilding the entire kernel.'],
                    ['What is the difference between deb and rpm?', 'They are package formats used by different distribution families, with different tools and metadata.'],
                    ['What does the initramfs do?', 'It provides the temporary user space needed to mount the real root filesystem during boot.'],
                ],
                mcq: [
                    'front' => 'Which component becomes PID 1 after boot?',
                    'correct' => 'systemd',
                    'distractors' => ['GRUB', 'The kernel'],
                    'explanation' => 'systemd is the init system that starts and supervises services after the kernel hands off.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the layers before you debug', 'One failing service → kernel, init, and app to check', 'One reboot restarts all three together'],
                    steps: [
                        'Name the layer where the fault appears.',
                        'Check the kernel log with dmesg first.',
                        'Check the init system for the unit state.',
                        'Check the application log last.',
                    ],
                    pair: [
                        'avoid' => 'A distribution chosen by desktop look alone.',
                        'prefer' => 'A distribution with the support and update model the team can run.',
                    ],
                    tip: 'A distribution is the kernel, the package manager, and the defaults together.',
                    glossary: [
                        'Kernel' => 'The core that talks to hardware and schedules processes.',
                        'Distribution' => 'A kernel plus the packages and defaults around it.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'shell-and-command-line',
                title: 'The Shell & Command Line',
                lessonTitle: 'The Shell: Navigation, Pipes, and Text Processing',
                description: 'Compose small commands into precise, repeatable operations.',
                subject: 'Linux',
                category: 'linux-shell',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'The shell is a programming environment',
                introParagraph: 'Most Linux administration is composition: one command produces data, another filters it, and a third acts on it. Understanding quoting, streams, and exit codes makes that composition reliable.',
                imageSrc: '/images/lessons/linux-administration/shell-command-line.svg',
                imageAlt: 'Diagram of standard input, output, error, pipes, and text filters',
                imageCaption: 'Pipes connect standard output to the next command\'s standard input.',
                sections: [
                    [
                        'heading' => 'Navigation and quoting',
                        'body' => 'The shell expands variables, globs, and command substitutions before running a command. Single quotes preserve everything literally; double quotes preserve most characters but allow variable expansion. Quote paths and variables unless you specifically need word splitting. Use <code>man</code> and <code>--help</code> to discover behaviour.',
                    ],
                    [
                        'heading' => 'Streams and redirection',
                        'body' => 'Every process has standard input, output, and error. <code>&gt;</code> overwrites a file, <code>&gt;&gt;</code> appends, and <code>2&gt;&amp;1</code> sends error output to the same place as standard output. A pipe connects stdout of one command to stdin of the next. Use <code>tee</code> when you need to see output and save it.',
                    ],
                    [
                        'heading' => 'Text processing tools',
                        'body' => '<code>grep</code> filters lines, <code>cut</code> selects fields, <code>sort</code> and <code>uniq</code> summarise, and <code>awk</code> handles structured records. <code>sed</code> transforms streams. <code>xargs</code> turns input into arguments, but filenames with spaces require null delimiters. Prefer tools that fail loudly over silent partial results.',
                    ],
                ],
                callout: 'Quote variables unless you have a reason not to.',
                objectives: ['Use quoting and expansion correctly', 'Redirect and pipe standard streams', 'Compose text-processing commands safely'],
                takeaways: ['The shell expands syntax before executing the command.', 'Pipes connect streams; they do not pass files.', 'Null delimiters protect filenames with spaces and newlines.'],
                basicPairs: [
                    ['What does 2>&1 do?', 'Redirects standard error to the current destination of standard output.'],
                    ['What is the difference between single and double quotes?', 'Single quotes preserve everything literally; double quotes allow variable and command expansion.'],
                    ['Why use find -print0 with xargs -0?', 'Null delimiters handle filenames containing spaces or newlines safely.'],
                    ['What does a pipeline do?', 'Connects the standard output of one command to the standard input of the next.'],
                ],
                mcq: [
                    'front' => 'What does 2>&1 do?',
                    'correct' => 'Redirects standard error to standard output',
                    'distractors' => ['Redirects stdout to a file', 'Duplicates a file descriptor to the terminal only'],
                    'explanation' => 'The sequence sends stderr to the current stdout destination.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the pipes before you parse', '1,000,000 lines through 4 commands → 4 processes', 'One awk pass → 1 process'],
                    steps: [
                        'Read the manual page before the flags.',
                        'Quote every path that contains a space.',
                        'Chain small commands with a pipe.',
                        'Test the command on one file first.',
                    ],
                    pair: [
                        'avoid' => 'A destructive command pasted without reading it.',
                        'prefer' => 'A dry run with ls or echo before the real command.',
                    ],
                    tip: 'A pipe sends standard output; 2>&1 sends the errors into it too.',
                    glossary: [
                        'Pipe' => 'The link that sends one command output into the next.',
                        'Standard error' => 'The separate stream for error messages.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'filesystem-and-permissions',
                title: 'Filesystems & Permissions',
                lessonTitle: 'Filesystem Hierarchy, Links, and Permissions',
                description: 'Navigate the Linux filesystem and grant exactly the access required.',
                subject: 'Linux',
                category: 'linux-shell',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Everything is a path',
                introParagraph: 'Linux presents devices, processes, and configuration through a single filesystem tree. Permissions then decide which identities may read, write, or execute each object.',
                imageSrc: '/images/lessons/linux-administration/filesystem-permissions.svg',
                imageAlt: 'Diagram of the filesystem hierarchy, permission bits, links, and umask',
                imageCaption: 'Ownership and mode bits determine access; the directory tree determines location.',
                sections: [
                    [
                        'heading' => 'The filesystem hierarchy',
                        'body' => 'Configuration lives under <code>/etc</code>, variable data under <code>/var</code>, user homes under <code>/home</code>, and optional software under <code>/opt</code>. <code>/tmp</code> is temporary and may be cleaned automatically. Mount points attach additional filesystems into the tree. Knowing the standard locations makes unfamiliar systems easier to inspect.',
                    ],
                    [
                        'heading' => 'Permissions and umask',
                        'body' => 'Each file has an owner, a group, and mode bits for user, group, and other. <code>chmod 640</code> grants read and write to the owner, read to the group, and nothing to others. The umask removes bits from newly created files and directories. Directories need execute permission to traverse and read permission to list.',
                    ],
                    [
                        'heading' => 'Links and special bits',
                        'body' => 'A hard link is another name for the same inode; a symbolic link stores a path to another object. The setuid bit runs a program with the file owner\'s privileges, setgid shares a directory\'s group, and the sticky bit restricts deletion in shared directories. ACLs and SELinux labels add finer policy when mode bits are insufficient.',
                    ],
                ],
                callout: 'Permission denied is a question about identity, not just mode bits.',
                objectives: ['Locate configuration, data, and runtime files by convention', 'Calculate and apply file permissions and umask', 'Distinguish hard links, symlinks, and special permission bits'],
                takeaways: ['The filesystem is a single tree with conventional mount points.', 'Directories require execute permission to traverse.', 'Special bits and ACLs extend, but complicate, the basic model.'],
                basicPairs: [
                    ['What does chmod 640 grant?', 'Owner read and write, group read, and no permissions for others.'],
                    ['What is the difference between a hard link and a symbolic link?', 'A hard link shares the same inode; a symlink stores a separate path that resolves to the target.'],
                    ['What does the sticky bit do on a directory?', 'Restricts deletion or renaming to the file owner, directory owner, or root.'],
                    ['Why does a directory need execute permission?', 'Execute permission allows traversing the directory to reach entries inside it.'],
                ],
                mcq: [
                    'front' => 'What does chmod 640 grant?',
                    'correct' => 'Owner read/write, group read, others none',
                    'distractors' => ['Owner read/write, group read/write, others read', 'Everyone read and write'],
                    'explanation' => '6 is read/write, 4 is read, and 0 is no access.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the modes before you chmod', '755 → owner writes, everyone reads and enters', '777 → everyone writes; avoid'],
                    steps: [
                        'Read the path and the owner before you change them.',
                        'Set the mode from who needs what.',
                        'Prefer a group over world permissions.',
                        'Check a link target before you delete it.',
                    ],
                    pair: [
                        'avoid' => 'A recursive chmod 777 to fix one file.',
                        'prefer' => 'The narrowest mode that lets the service read its files.',
                    ],
                    tip: 'The sticky bit on /tmp stops users deleting each other files.',
                    glossary: [
                        'Mode' => 'The read, write, and execute bits for owner, group, and others.',
                        'Hard link' => 'A second name for the same file content.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'processes-and-jobs',
                title: 'Processes, Signals & Jobs',
                lessonTitle: 'Processes, Signals, and Job Control',
                description: 'Inspect, control, and terminate processes without losing work.',
                subject: 'Linux',
                category: 'linux-system',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Every running program is a process',
                introParagraph: 'Linux tracks processes by PID and organises them into a parent-child tree. Signals are the primary way to ask a process to change behaviour, and job control keeps interactive work manageable.',
                imageSrc: '/images/lessons/linux-administration/processes-signals.svg',
                imageAlt: 'Diagram of process states, parent and child processes, signals, and job control',
                imageCaption: 'Signals request behaviour; the kernel enforces state transitions.',
                sections: [
                    [
                        'heading' => 'Process lifecycle and states',
                        'body' => 'A process is created by fork or clone and typically replaced by exec. It has a PID, a parent PID, an owner, and a state such as running, sleeping, or stopped. When a child exits, the parent must reap it; otherwise it remains a zombie. Orphans are adopted by init or a subreaper.',
                    ],
                    [
                        'heading' => 'Signals',
                        'body' => 'Signals are asynchronous notifications. <code>SIGTERM</code> asks a process to terminate gracefully, <code>SIGKILL</code> forces termination and cannot be caught, and <code>SIGHUP</code> often means reload configuration. <code>SIGINT</code> comes from Ctrl+C. Use <code>kill</code> or <code>pkill</code> with a specific signal and verify the result.',
                    ],
                    [
                        'heading' => 'Job control and priority',
                        'body' => 'The shell can suspend a foreground job with Ctrl+Z, resume it in the background with <code>bg</code>, and bring it forward with <code>fg</code>. <code>nohup</code> and terminal multiplexers keep work alive after logout. Nice values influence CPU scheduling but do not guarantee priority; I/O and memory pressure can dominate.',
                    ],
                ],
                callout: 'Try SIGTERM before SIGKILL; one allows cleanup.',
                objectives: ['Inspect process state and parentage', 'Choose appropriate signals and verify termination', 'Manage interactive and background jobs'],
                takeaways: ['Zombies are exited children waiting to be reaped.', 'SIGKILL cannot be handled and risks data loss.', 'Job control is per terminal; multiplexers survive disconnects.'],
                basicPairs: [
                    ['Which signal cannot be caught or ignored?', 'SIGKILL.'],
                    ['What is a zombie process?', 'An exited process whose parent has not yet read its exit status, so its entry remains in the process table.'],
                    ['What does SIGTERM normally request?', 'A graceful shutdown that lets the process clean up resources.'],
                    ['What does nice change?', 'The CPU scheduling priority hint for a process, not a hard guarantee of resources.'],
                ],
                mcq: [
                    'front' => 'Which signal cannot be caught or ignored?',
                    'correct' => 'SIGKILL',
                    'distractors' => ['SIGTERM', 'SIGHUP'],
                    'explanation' => 'SIGKILL is enforced by the kernel and cannot be handled by the process.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the processes before you kill', 'One service with 20 workers → 20 processes to stop', 'SIGTERM lets each one finish'],
                    steps: [
                        'Find the process id and its parent.',
                        'Send SIGTERM before SIGKILL.',
                        'Check the exit status after the wait.',
                        'Keep the job in the foreground while you test.',
                    ],
                    pair: [
                        'avoid' => 'A kill -9 as the first response to a stuck process.',
                        'prefer' => 'SIGTERM, a short wait, then SIGKILL.',
                    ],
                    tip: 'SIGKILL cannot be caught, so the process cannot clean up.',
                    glossary: [
                        'Signal' => 'A short message the kernel sends to a process.',
                        'Zombie' => 'A finished process whose parent has not read its status.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'users-groups-and-sudo',
                title: 'Users, Groups & Privilege',
                lessonTitle: 'Users, Groups, PAM, and Privilege Management',
                description: 'Grant administrative access without creating standing root access.',
                subject: 'Linux',
                category: 'linux-system',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Identity is the root of access control',
                introParagraph: 'Every process runs as a user and a set of groups. Managing accounts, authentication, and sudo policy is the difference between controlled administration and shared root passwords.',
                imageSrc: '/images/lessons/linux-administration/users-groups-sudo.svg',
                imageAlt: 'Diagram of passwd and shadow files, groups, sudo policy, and PAM authentication',
                imageCaption: 'Users and groups define identity; PAM and sudo define how privilege is granted.',
                sections: [
                    [
                        'heading' => 'Accounts and identity files',
                        'body' => '<code>/etc/passwd</code> maps usernames to UIDs, home directories, and shells. <code>/etc/shadow</code> stores password hashes and aging data readable only by root. Groups in <code>/etc/group</code> grant shared access. System accounts run services with no interactive login; UID 0 is root and should be used sparingly.',
                    ],
                    [
                        'heading' => 'sudo and least privilege',
                        'body' => 'sudo runs a command as another user according to <code>/etc/sudoers</code>. Grant specific commands to specific groups rather than unrestricted ALL access. Avoid NOPASSWD except for narrowly scoped automation. Use <code>visudo</code> to validate syntax, and log sudo activity for accountability.',
                    ],
                    [
                        'heading' => 'PAM and SSH authentication',
                        'body' => 'PAM stacks modules for authentication, account checks, and session setup. Password quality, lockout, and MFA are configured there. For SSH, prefer key-based authentication, disable direct root login, and restrict which users may connect. Private keys belong on the client, protected by a passphrase.',
                    ],
                ],
                callout: 'Root is not a troubleshooting tool; it is a risk decision.',
                objectives: ['Manage local users, groups, and password policy', 'Write least-privilege sudo rules', 'Harden SSH and explain PAM\'s role'],
                takeaways: ['Shadow keeps password hashes out of world-readable files.', 'Sudo should grant commands, not blanket identity.', 'SSH private keys are credentials and need protection.'],
                basicPairs: [
                    ['Which file stores hashed passwords on modern Linux?', '/etc/shadow, readable only by root.'],
                    ['Why avoid NOPASSWD in sudoers?', 'It removes the authentication barrier, so anyone who compromises the account gains immediate privileged execution.'],
                    ['What does PAM do?', 'It provides a modular framework for authentication, account, password, and session policies.'],
                    ['Why disable SSH root login?', 'It removes a well-known privileged target and forces administrators to use accountable named accounts.'],
                ],
                mcq: [
                    'front' => 'Which file stores password hashes on modern Linux?',
                    'correct' => '/etc/shadow',
                    'distractors' => ['/etc/passwd', '/etc/group'],
                    'explanation' => 'Shadow restricts password hashes to root, unlike world-readable passwd.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the sudo rules before you grant', '50 users with full sudo → 50 ways to become root', '5 named commands → a much smaller surface'],
                    steps: [
                        'Create a named account for each person.',
                        'Grant the smallest sudo command set.',
                        'Use a group for shared access.',
                        'Remove the account the day the person leaves.',
                    ],
                    pair: [
                        'avoid' => 'A shared root login for a team.',
                        'prefer' => 'Named accounts with sudo rules per role.',
                    ],
                    tip: 'A sudo rule that names the command also names the arguments it allows.',
                    glossary: [
                        'sudo' => 'A command that runs one action with another user rights.',
                        'PAM' => 'The framework that checks how a user may log in.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'packages-and-updates',
                title: 'Packages & Patching',
                lessonTitle: 'Package Management and Security Patching',
                description: 'Keep software current without breaking the system.',
                subject: 'Linux',
                category: 'linux-system',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Updates are a controlled change process',
                introParagraph: 'Package managers resolve dependencies and verify signatures. Patching is not just running upgrade; it is deciding what to apply, when to reboot, and how to roll back.',
                imageSrc: '/images/lessons/linux-administration/packages-updates.svg',
                imageAlt: 'Diagram of repositories, package metadata, dependency resolution, and patching',
                imageCaption: 'Repositories, signatures, and dependency metadata make package installation verifiable.',
                sections: [
                    [
                        'heading' => 'Repositories and package formats',
                        'body' => 'Debian-family systems use dpkg and apt; Red Hat-family systems use rpm and dnf. Repositories publish metadata and signed packages. Import only trusted repository keys, and understand that adding a third-party repository grants its maintainers significant influence over your system.',
                    ],
                    [
                        'heading' => 'Update, upgrade, and pinning',
                        'body' => 'Refreshing metadata is separate from installing updates. Review what will change before applying, especially kernel and library upgrades. Version pinning and holds can protect critical packages, but they also accumulate risk. Use snapshots or staged rollouts for fleets so a bad update does not hit everything at once.',
                    ],
                    [
                        'heading' => 'Patch operations and reboots',
                        'body' => 'Prioritise security updates using vendor advisories and CVE data. Some updates require a reboot or service restart to take effect. Live patching can defer kernel reboots but does not eliminate them forever. Verify the running version after patching, and keep a rollback path for regressions.',
                    ],
                ],
                callout: 'An unpatched system is a known vulnerability with a schedule.',
                objectives: ['Use apt or dnf to manage packages safely', 'Plan updates with dependencies and rollback in mind', 'Verify that patched versions are actually running'],
                takeaways: ['Metadata refresh and package upgrade are separate steps.', 'Third-party repositories expand both capability and trust surface.', 'A patch is not complete until the running service uses it.'],
                basicPairs: [
                    ['Which command refreshes apt metadata?', 'apt update; it does not install upgrades by itself.'],
                    ['What is a package hold?', 'A pin that prevents a package from being automatically upgraded.'],
                    ['Why verify the running version after patching?', 'The package may be installed while the old process or kernel is still running until restart or reboot.'],
                    ['What risk do third-party repositories introduce?', 'Their packages and signing keys become part of your trust and update chain.'],
                ],
                mcq: [
                    'front' => 'Which command refreshes apt package metadata?',
                    'correct' => 'apt update',
                    'distractors' => ['apt upgrade', 'apt install'],
                    'explanation' => 'apt update refreshes metadata; apt upgrade installs available updates.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the pending updates before you patch', '200 packages with 12 security fixes → 12 to apply now', 'A kernel update may need a restart'],
                    steps: [
                        'Refresh the package index first.',
                        'Read the security list before the full upgrade.',
                        'Apply the security updates first.',
                        'Restart the services that use the updated libraries.',
                    ],
                    pair: [
                        'avoid' => 'A full upgrade on a production host at peak load.',
                        'prefer' => 'Security updates in a change window with a rollback plan.',
                    ],
                    tip: 'A library update needs a service restart before the fix is live.',
                    glossary: [
                        'Repository' => 'A source of packages the system can install from.',
                        'Dependency' => 'A package another package needs to run.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'systemd-and-services',
                title: 'systemd Services & Logs',
                lessonTitle: 'systemd: Units, Services, Timers, and Journald',
                description: 'Manage services declaratively and diagnose startup failures.',
                subject: 'Linux',
                category: 'linux-system',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'systemd is a service manager, not just init',
                introParagraph: 'systemd starts units, resolves dependencies, restarts failed services, and collects logs. Understanding units and the journal makes service operations predictable.',
                imageSrc: '/images/lessons/linux-administration/systemd-services.svg',
                imageAlt: 'Diagram of systemd units, dependencies, service lifecycle, and journald',
                imageCaption: 'Units declare desired state; systemd resolves dependencies and supervises processes.',
                sections: [
                    [
                        'heading' => 'Units, targets, and dependencies',
                        'body' => 'A unit file describes a service, socket, timer, mount, or target. Targets group units into boot states. <code>WantedBy=multi-user.target</code> controls enablement, while <code>After</code> and <code>Requires</code> express ordering and dependency. Enabling creates the symlink that makes a unit start at boot; starting runs it only for the current session.',
                    ],
                    [
                        'heading' => 'Writing a reliable service',
                        'body' => 'Set <code>ExecStart</code> to an absolute path, choose a dedicated <code>User</code>, and define <code>Restart</code> behaviour with a delay. Load secrets from an environment file with restrictive permissions or a credential store. Harden with <code>NoNewPrivileges</code>, <code>ProtectSystem</code>, and restricted write paths where compatible.',
                    ],
                    [
                        'heading' => 'Journald and timers',
                        'body' => '<code>journalctl -u service</code> shows unit logs; <code>-f</code> follows and <code>--since</code> narrows time. Persistent journals survive reboot if configured. A timer replaces cron for system jobs and offers monotonic or calendar scheduling, randomised delay, and dependency integration. Test the timer\'s next run with <code>systemctl list-timers</code>.',
                    ],
                ],
                callout: 'Enable makes it survive reboot; start only runs it now.',
                objectives: ['Explain units, targets, and dependency ordering', 'Write and harden a systemd service', 'Diagnose services with journalctl and timers'],
                takeaways: ['Enablement is persistent; starting is immediate.', 'Unit files make runtime assumptions explicit.', 'Journald and timers centralise logs and scheduled work.'],
                basicPairs: [
                    ['What does systemctl enable do?', 'Creates the dependency symlinks so the unit starts at boot; it does not start it immediately.'],
                    ['Which command shows a unit\'s status and recent logs?', 'systemctl status unit, optionally followed by journalctl -u unit for full logs.'],
                    ['What is the difference between After and Requires?', 'After controls ordering; Requires adds a dependency that must succeed.'],
                    ['Why run a service as a dedicated user?', 'It limits the damage if the service is compromised and separates its permissions from other workloads.'],
                ],
                mcq: [
                    'front' => 'What does systemctl enable do?',
                    'correct' => 'Makes the unit start at boot without starting it now',
                    'distractors' => ['Starts the unit immediately', 'Reloads the unit file only, with no restart'],
                    'explanation' => 'Enablement configures boot-time activation; start activates the unit now.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the units before you enable', 'One service with 3 timers → 4 units to check', 'A failed unit → one line in journalctl'],
                    steps: [
                        'Read the unit status and the last log lines.',
                        'Enable the unit for boot and start it now.',
                        'Check the timer schedule before you rely on it.',
                        'Read the journal for the same time window.',
                    ],
                    pair: [
                        'avoid' => 'A service started by hand and never enabled.',
                        'prefer' => 'A unit enabled at boot with a restart policy.',
                    ],
                    tip: 'Enable changes boot; start changes the current state.',
                    glossary: [
                        'Unit' => 'A file that describes one service, timer, or mount.',
                        'Journal' => 'The systemd log of services and kernel messages.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'networking-and-ssh',
                title: 'Linux Networking & SSH',
                lessonTitle: 'Linux Networking, DNS, and Secure Shell',
                description: 'Configure interfaces and administer hosts remotely and safely.',
                subject: 'Linux',
                category: 'linux-infrastructure',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'The network is configured by layers',
                introParagraph: 'An interface needs an address, a route, and name resolution. SSH then provides encrypted remote administration, but only if keys and access policy are managed well.',
                imageSrc: '/images/lessons/linux-administration/networking-ssh.svg',
                imageAlt: 'Diagram of interfaces, routes, DNS resolution, and SSH key authentication',
                imageCaption: 'Addresses, routes, and DNS must all work before remote access succeeds.',
                sections: [
                    [
                        'heading' => 'Interfaces, addresses, and routes',
                        'body' => '<code>ip addr</code> shows interface addresses and state; <code>ip route</code> shows the routing table. NetworkManager or systemd-networkd can manage configuration persistently. A default route sends off-subnet traffic to a gateway. Changing an address without updating DNS or firewall policy creates silent failures.',
                    ],
                    [
                        'heading' => 'DNS and diagnostics',
                        'body' => '<code>resolvectl</code> or <code>/etc/resolv.conf</code> defines resolvers. <code>dig</code> queries DNS directly, <code>ss</code> shows sockets, and <code>tcpdump</code> captures packets. Test by layer: link state, address, route, DNS, TCP port, then application. A successful ping does not prove that DNS or the service is healthy.',
                    ],
                    [
                        'heading' => 'SSH keys and hardening',
                        'body' => 'Generate a key pair, protect the private key with a passphrase, and copy only the public key to <code>authorized_keys</code>. Use <code>~/.ssh/config</code> for host aliases and identity files. Disable password authentication and direct root login where possible, restrict users and source addresses, and use agent forwarding cautiously.',
                    ],
                ],
                callout: 'SSH keys are credentials; treat private keys like passwords.',
                objectives: ['Inspect and configure Linux network settings', 'Diagnose DNS, routing, and socket problems', 'Harden SSH access with keys and policy'],
                takeaways: ['Address, route, and DNS failures produce different symptoms.', 'ss reveals listening services and active connections.', 'A private key must never leave the client it belongs to.'],
                basicPairs: [
                    ['Which command shows listening TCP sockets with processes?', 'ss -lntp.'],
                    ['What does a default route do?', 'Forwards traffic destined for networks with no more specific route, usually to the gateway.'],
                    ['Why protect an SSH private key with a passphrase?', 'It limits the impact of a stolen key file and forces an additional authentication factor.'],
                    ['Does a successful ping prove DNS works?', 'No. Ping can use an IP address and bypass name resolution entirely.'],
                ],
                mcq: [
                    'front' => 'Which command shows listening TCP sockets with processes?',
                    'correct' => 'ss -lntp',
                    'distractors' => ['ip addr', 'dig'],
                    'explanation' => 'ss lists sockets; -l shows listeners, -n numeric ports, -t TCP, and -p processes.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the listeners before you debug', 'One host with 15 open ports → 15 ways in', 'An allow list of 2 ports → 2'],
                    steps: [
                        'List the listening sockets with ss.',
                        'Check the DNS answer before the connection.',
                        'Read the SSH authentication log.',
                        'Keep keys per person and disable password login.',
                    ],
                    pair: [
                        'avoid' => 'Password login open to the internet on port 22.',
                        'prefer' => 'Key-only login from named addresses.',
                    ],
                    tip: 'ss -tlnp shows the port, the listener, and the process in one line.',
                    glossary: [
                        'Listening socket' => 'A port a program waits on for connections.',
                        'Public key' => 'The key half that proves a client without sending a secret.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'storage-and-filesystems',
                title: 'Disks, LVM & Filesystems',
                lessonTitle: 'Disks, LVM, Filesystems, and Mounts',
                description: 'Provision storage that can grow and recover.',
                subject: 'Linux',
                category: 'linux-infrastructure',
                estimatedMinutes: 36,
                lessonMinutes: 22,
                introHeading: 'Storage is layered',
                introParagraph: 'Physical disks contain partitions, volume managers combine them into logical volumes, and filesystems organise files on top. Each layer can fail and must be inspected separately.',
                imageSrc: '/images/lessons/linux-administration/storage-lvm.svg',
                imageAlt: 'Diagram of disks, partitions, LVM volume groups, filesystems, and mounts',
                imageCaption: 'LVM inserts a flexible logical layer between physical disks and filesystems.',
                sections: [
                    [
                        'heading' => 'Disks, partitions, and mounts',
                        'body' => '<code>lsblk</code> shows the block-device tree. GPT partitioning supports large disks and many partitions. A filesystem must be mounted at a directory to be used, and <code>/etc/fstab</code> makes mounts persistent. A bad fstab entry can prevent boot; use <code>nofail</code> for non-critical mounts and verify with <code>mount -a</code>.',
                    ],
                    [
                        'heading' => 'LVM and capacity',
                        'body' => 'LVM groups physical volumes into a volume group and carves logical volumes from it. You can extend a logical volume and grow the filesystem online, often without unmounting. Snapshots capture a point-in-time view but consume space and are not independent backups. Monitor free extents before they become an outage.',
                    ],
                    [
                        'heading' => 'Filesystems and integrity',
                        'body' => 'ext4 and XFS are common local filesystems with different strengths. Inodes store metadata; running out of inodes looks like a full disk. <code>df</code> shows capacity, <code>du</code> shows usage by path, and <code>fsck</code> checks consistency offline. NFS adds network failure modes, so mount options and timeouts matter.',
                    ],
                ],
                callout: 'A snapshot is not a backup until it is stored somewhere else.',
                objectives: ['Inspect block devices, partitions, and mounts', 'Extend storage with LVM safely', 'Diagnose capacity and filesystem integrity issues'],
                takeaways: ['Every storage layer has its own failure modes.', 'LVM enables flexible growth but still needs capacity monitoring.', 'Snapshots on the same volume do not survive its loss.'],
                basicPairs: [
                    ['What does LVM let you do?', 'Combine physical devices into volume groups and resize logical volumes flexibly.'],
                    ['What is the difference between df and du?', 'df reports filesystem capacity; du reports space used by files and directories.'],
                    ['Why can a disk be full when df shows free space?', 'The filesystem may have exhausted inodes, so no new files can be created even with free bytes.'],
                    ['Why add nofail to non-critical fstab entries?', 'It allows boot to continue if the device is unavailable, preventing a storage outage from becoming a boot outage.'],
                ],
                mcq: [
                    'front' => 'What does LVM let you do?',
                    'correct' => 'Resize logical volumes across physical devices',
                    'distractors' => ['Replace DNS resolution', 'Compress network traffic between data centres'],
                    'explanation' => 'LVM abstracts physical storage into volume groups and resizable logical volumes.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the free space before you grow a volume', '100 GB used of 120 GB → 20 GB free', 'LVM adds space without a remount'],
                    steps: [
                        'Read the current space with df and du.',
                        'Find what is using the space first.',
                        'Extend the logical volume, then the filesystem.',
                        'Mount the result and check the fstab entry.',
                    ],
                    pair: [
                        'avoid' => 'A volume grown but the filesystem left small.',
                        'prefer' => 'Volume and filesystem grown together.',
                    ],
                    tip: 'A full disk can stop a service before the app reports any error.',
                    glossary: [
                        'LVM' => 'A layer that pools disks into resizable volumes.',
                        'Mount' => 'Attaching a filesystem to a folder path.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'scripting-and-cron',
                title: 'Bash Scripting & Scheduling',
                lessonTitle: 'Bash Scripting, Cron, and systemd Timers',
                description: 'Automate administration with scripts that fail safely.',
                subject: 'Linux',
                category: 'linux-security',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Automation needs the same care as production code',
                introParagraph: 'A shell script is a program with no compiler to catch mistakes. Strict modes, quoting, traps, and logging are what keep scheduled automation from causing silent damage.',
                imageSrc: '/images/lessons/linux-administration/scripting-cron.svg',
                imageAlt: 'Diagram of a Bash script, error handling, cron schedule, and systemd timer',
                imageCaption: 'Strict shell options and logging turn fragile one-liners into operable automation.',
                sections: [
                    [
                        'heading' => 'Script structure and strict mode',
                        'body' => 'Start with a shebang and enable <code>set -euo pipefail</code> so failures, unset variables, and pipeline errors stop execution. Quote expansions, use <code>[[ ]]</code> for tests, and prefer functions with named arguments. Avoid parsing <code>ls</code> output; use globs or <code>find -print0</code>.',
                    ],
                    [
                        'heading' => 'Errors, traps, and temporary files',
                        'body' => 'A <code>trap</code> on EXIT or ERR can clean up temporary files and emit a failure message. Use <code>mktemp</code> for scratch space and remove it on every exit path. Check command availability and required arguments before doing work. Write progress to stderr and machine-readable results to stdout.',
                    ],
                    [
                        'heading' => 'Cron and systemd timers',
                        'body' => 'Cron entries specify minute, hour, day, month, and weekday. Cron provides a minimal environment, so use absolute paths and set required variables. Redirect output to a log or alerting system. systemd timers offer calendar or monotonic scheduling, dependency handling, and journal integration, and are often easier to observe.',
                    ],
                ],
                callout: 'A cron job inherits almost nothing from your interactive shell.',
                objectives: ['Write Bash scripts with strict error handling', 'Clean up resources with traps and temporary files', 'Schedule and observe cron or systemd timer jobs'],
                takeaways: ['Strict mode converts silent failures into visible ones.', 'Cron\'s environment is minimal and must be made explicit.', 'Every scheduled job needs logging and overlap protection.'],
                basicPairs: [
                    ['What does set -e do?', 'Exits the script when a command fails, unless the failure is handled in a condition.'],
                    ['Why is cron output often lost?', 'Cron has no interactive terminal; output must be redirected or captured by the scheduler to be useful.'],
                    ['What does a trap on EXIT run?', 'Commands that execute when the script exits, including on error, which is useful for cleanup.'],
                    ['Why avoid parsing ls output?', 'Filenames can contain spaces and newlines; globs or null-delimited find output are safer.'],
                ],
                mcq: [
                    'front' => 'What does set -e do?',
                    'correct' => 'Exit when a command fails',
                    'distractors' => ['Enable debugging output', 'Ignore all errors'],
                    'explanation' => 'set -e stops execution on an unhandled non-zero command status.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the run time before you schedule', 'A 70-minute job on a 60-minute timer → overlap', 'A lock file stops the second run'],
                    steps: [
                        'Write the script with set -e and quoted variables.',
                        'Test it by hand as the same user with the same path.',
                        'Add a lock against overlapping runs.',
                        'Send the output to a log file.',
                    ],
                    pair: [
                        'avoid' => 'A cron job with a relative path that works only by hand.',
                        'prefer' => 'A cron job with absolute paths and a log file.',
                    ],
                    tip: 'A cron job runs with a small environment; set the PATH yourself.',
                    glossary: [
                        'Cron' => 'The scheduler that runs a command on a fixed time pattern.',
                        'Exit status' => 'The number a command returns to show success or failure.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'performance-and-troubleshooting',
                title: 'Performance & Troubleshooting',
                lessonTitle: 'Performance Analysis and Systematic Troubleshooting',
                description: 'Find the real bottleneck instead of guessing at symptoms.',
                subject: 'Linux',
                category: 'linux-security',
                estimatedMinutes: 36,
                lessonMinutes: 22,
                introHeading: 'Measure before changing',
                introParagraph: 'High load can come from CPU, memory, disk, or network. The only reliable way to find the bottleneck is to observe each resource and correlate it with the workload.',
                imageSrc: '/images/lessons/linux-administration/performance-troubleshooting.svg',
                imageAlt: 'Diagram of CPU, memory, disk, and network tools used in troubleshooting',
                imageCaption: 'Resource metrics narrow the search before logs and traces explain the cause.',
                sections: [
                    [
                        'heading' => 'Load, CPU, and memory',
                        'body' => '<code>uptime</code> shows load averages, which count runnable and uninterruptible tasks. They are not CPU percentages. <code>top</code> or <code>ps</code> identifies CPU consumers; <code>free -h</code> distinguishes available memory from cache. Swap activity and OOM kills indicate memory pressure, not simply low free memory.',
                    ],
                    [
                        'heading' => 'Disk and network',
                        'body' => '<code>iostat -x</code> reveals utilisation and latency; <code>iotop</code> attributes I/O to processes. <code>df -h</code> and <code>df -i</code> catch capacity and inode exhaustion. <code>ss</code> shows sockets and queues, while <code>tcpdump</code> captures traffic when counters are insufficient. Correlate timestamps across tools.',
                    ],
                    [
                        'heading' => 'Logs, traces, and change control',
                        'body' => '<code>journalctl</code> and <code>dmesg</code> surface service and kernel errors. <code>strace</code> traces system calls for a stuck process, and <code>perf</code> profiles CPU usage. Reproduce the issue, change one variable, and record the result. Check recent deployments, configuration changes, and certificate expirations before deep-diving.',
                    ],
                ],
                callout: 'Load average is a queue length, not a CPU percentage.',
                objectives: ['Interpret CPU, memory, disk, and network metrics', 'Use tracing tools to investigate stuck processes', 'Apply a repeatable troubleshooting method'],
                takeaways: ['Correlate metrics with the workload before optimizing.', 'Available memory includes reclaimable cache.', 'Recent changes are a primary source of incidents.'],
                basicPairs: [
                    ['Which tool traces system calls?', 'strace, which shows the syscalls a process makes and their results.'],
                    ['What does a high load average mean?', 'More tasks are runnable or waiting on uninterruptible I/O; it is not a direct CPU utilisation percentage.'],
                    ['How do you check inode exhaustion?', 'df -i shows inode usage per filesystem.'],
                    ['Why check recent changes first?', 'Most incidents correlate with a deployment, configuration change, expiry, or capacity change.'],
                ],
                mcq: [
                    'front' => 'Which tool traces system calls made by a process?',
                    'correct' => 'strace',
                    'distractors' => ['df', 'dig'],
                    'explanation' => 'strace attaches to a process and reports system calls and signals.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Measure before you change anything', 'One slow request → CPU, memory, disk, and network to check', 'One top snapshot shows which one'],
                    steps: [
                        'Reproduce the slow case first.',
                        'Measure CPU, memory, disk, and network.',
                        'Find the heaviest process and its system calls.',
                        'Change one setting and measure again.',
                    ],
                    pair: [
                        'avoid' => 'A performance fix chosen from a hunch.',
                        'prefer' => 'A fix chosen from a measurement you can repeat.',
                    ],
                    tip: 'A load average near the CPU count means the run queue is full.',
                    glossary: [
                        'Load average' => 'The average number of runnable and waiting processes.',
                        'strace' => 'A tool that shows the system calls one process makes.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'hardening-and-backups',
                title: 'Hardening & Backups',
                lessonTitle: 'Hardening, Auditing, and Backup Recovery',
                description: 'Reduce attack surface and prove you can recover.',
                subject: 'Linux',
                category: 'linux-security',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Assume the host will be attacked and will fail',
                introParagraph: 'Hardening reduces the chance and impact of compromise; backups restore service when prevention fails. Both need baselines and regular verification, not one-time configuration.',
                imageSrc: '/images/lessons/linux-administration/hardening-backups.svg',
                imageAlt: 'Diagram of service minimisation, SELinux, auditd, and backup verification',
                imageCaption: 'Baselines, mandatory access control, and tested restores make hardening durable.',
                sections: [
                    [
                        'heading' => 'Minimise and harden the host',
                        'body' => 'Remove unused packages and disable unnecessary services. Restrict listening ports with a host firewall. Harden SSH, enable automatic security updates where appropriate, and set password aging. SELinux or AppArmor adds mandatory access control that confines a compromised service even when it runs as a normal user.',
                    ],
                    [
                        'heading' => 'Audit and verify',
                        'body' => 'Enable auditd for security-relevant events and protect log integrity. Use a configuration baseline such as CIS Benchmarks and scan with tools like Lynis. Review sudo, authentication, and privilege changes regularly. File integrity monitoring detects unexpected changes to binaries and configuration.',
                    ],
                    [
                        'heading' => 'Backups and recovery',
                        'body' => 'Follow 3-2-1: three copies, two media, one offsite or offline. Encrypt backups and restrict restore credentials. Test restores on a schedule and measure recovery time and data loss against RTO and RPO. A backup job that reports success but cannot restore is worse than no backup because it creates false confidence.',
                    ],
                ],
                callout: 'Hardening without backups just makes failures cleaner.',
                objectives: ['Reduce attack surface and enforce mandatory access control', 'Audit privileged activity and configuration drift', 'Design and test a recoverable backup strategy'],
                takeaways: ['Every running service is part of the attack surface.', 'SELinux and AppArmor limit damage beyond Unix permissions.', 'Recovery must be tested, timed, and owned.'],
                basicPairs: [
                    ['What does SELinux enforce?', 'Mandatory access control policy that constrains what processes can access, even if they run as root.'],
                    ['What does auditd record?', 'Security-relevant system events such as privilege changes, file access, and policy violations.'],
                    ['Why keep one backup offline or immutable?', 'Ransomware and compromised credentials cannot encrypt or delete a copy they cannot reach.'],
                    ['What makes a backup credible?', 'A recent, successful restore test that meets the required recovery time and data-loss targets.'],
                ],
                mcq: [
                    'front' => 'What does SELinux enforce?',
                    'correct' => 'Mandatory access control policy',
                    'distractors' => ['Password complexity only', 'Network address translation'],
                    'explanation' => 'SELinux confines processes according to policy beyond traditional Unix permissions.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the exposed services before you harden', '1 host with 20 open ports → 20 surfaces to review', '5 required ports → 5 to defend'],
                    steps: [
                        'Remove the services you do not need.',
                        'Restrict the ones that must stay.',
                        'Turn on the audit and keep the log off the host.',
                        'Restore a backup into a test host.',
                    ],
                    pair: [
                        'avoid' => 'A hardening checklist applied with no test.',
                        'prefer' => 'One change per service, tested and logged.',
                    ],
                    tip: 'A backup that has never been restored is not yet a backup.',
                    glossary: [
                        'Hardening' => 'Removing or restricting what an attacker can use.',
                        'SELinux' => 'A policy layer that limits what a process may touch.',
                    ],
                ),
            ),
        ];
    }
}
