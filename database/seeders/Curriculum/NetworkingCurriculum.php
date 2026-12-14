<?php

namespace Database\Seeders\Curriculum;

class NetworkingCurriculum extends CourseCurriculum
{
    public function course(): array
    {
        return [
            'name' => 'Computer Networking & TCP/IP Fundamentals',
            'description' => 'Build a working model of modern networks: media and devices, Ethernet and IP, subnetting, routing, core services, wireless, and defensive segmentation.',
            'module_title' => 'Network Fundamentals',
            'module_description' => 'Twelve lessons covering the OSI and TCP/IP models, IPv4 and IPv6, switching and routing, core services, wireless, security controls, and troubleshooting.',
            'learner_badge_name' => 'Network Fundamentals Associate',
            'learner_badge_description' => 'Completed all 12 lessons in Computer Networking & TCP/IP Fundamentals.',
        ];
    }

    public function categories(): array
    {
        return [
            [
                'name' => 'Addressing & Routing',
                'slug' => 'network-addressing',
                'description' => 'Topologies, Ethernet, IP addressing, and routing.',
                'sort_order' => 1,
            ],
            [
                'name' => 'Protocols & Services',
                'slug' => 'network-protocols',
                'description' => 'VLANs, transport protocols, DNS, DHCP, NAT, and HTTP.',
                'sort_order' => 2,
            ],
            [
                'name' => 'Wireless & Security',
                'slug' => 'wireless-security',
                'description' => 'Wi-Fi design, firewalls, VPNs, and zero-trust segmentation.',
                'sort_order' => 3,
            ],
            [
                'name' => 'Network Operations',
                'slug' => 'network-operations',
                'description' => 'Troubleshooting methods, tools, and evidence gathering.',
                'sort_order' => 4,
            ],
        ];
    }

    public function topics(): array
    {
        return [
            $this->topic(
                slug: 'network-topologies-and-media',
                title: 'Topologies, Media & Devices',
                lessonTitle: 'Network Topologies, Media Types, and Devices',
                description: 'Map the physical and logical pieces that make a network work.',
                subject: 'Computer Networking',
                category: 'network-addressing',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Every network is a set of trade-offs',
                introParagraph: 'Topology, media, and device choice determine how a network fails, how much it costs, and how hard it is to troubleshoot. Start with the shape before memorising the boxes.',
                imageSrc: '/images/lessons/networking/topologies-media.svg',
                imageAlt: 'Diagram of star and mesh topologies with copper, fiber, switches, and routers',
                imageCaption: 'Physical layout and forwarding devices solve different problems at different layers.',
                sections: [
                    [
                        'heading' => 'LAN, WAN, and topology',
                        'body' => 'A local area network spans a home, office, or campus. A wide area network connects sites across provider infrastructure. Star topology centralises connections on a switch and is the default in Ethernet LANs. Mesh topology adds redundant paths, which improves resilience but increases cabling and configuration cost.',
                    ],
                    [
                        'heading' => 'Media types',
                        'body' => 'Twisted-pair copper such as Cat 5e and Cat 6 carries Ethernet for short runs and is inexpensive, but it is sensitive to electromagnetic interference and distance limits. Fiber uses light for long runs and high bandwidth with immunity to electrical interference. Wireless adds mobility at the cost of shared, variable spectrum.',
                    ],
                    [
                        'heading' => 'Devices and their layer',
                        'body' => 'Hubs repeat signals to every port. Switches forward frames by MAC address and create separate collision domains. Routers forward packets between IP networks. Firewalls enforce policy, access points bridge wireless and wired, and modems translate the provider\'s physical medium. Match the device to the layer you need to control.',
                    ],
                ],
                callout: 'The topology you draw and the topology that forwards packets are often different.',
                objectives: ['Compare LAN and WAN topologies', 'Choose copper, fiber, or wireless media for a scenario', 'Place hubs, switches, routers, firewalls, and access points at the right layer'],
                takeaways: ['Topology controls paths, cost, and resilience.', 'Media choice balances distance, bandwidth, and interference.', 'Each device operates at a specific layer and solves a specific problem.'],
                basicPairs: [
                    ['Which device forwards packets between different IP networks?', 'A router. Switches forward frames within a local network.'],
                    ['What is the main advantage of fiber over copper?', 'Longer distance and higher bandwidth with immunity to electromagnetic interference.'],
                    ['What is a broadcast domain?', 'The set of devices that receive a Layer 2 broadcast; switches extend it, routers and VLANs separate it.'],
                    ['Why is a mesh topology more resilient than a star?', 'It provides multiple paths, so one link failure does not necessarily isolate a node.'],
                ],
                mcq: [
                    'front' => 'Which device forwards packets between different IP networks?',
                    'correct' => 'Router',
                    'distractors' => ['Switch', 'Hub'],
                    'explanation' => 'Routers make forwarding decisions based on IP networks and routing tables.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the links before you draw the topology', '50 devices in a star → 50 links and 1 switch', 'The same 50 devices in a full mesh → 1,225 links'],
                    steps: [
                        'List the devices and where they sit.',
                        'Choose a topology from the failure cost.',
                        'Pick the medium for the distance and speed.',
                        'Find the single point of failure in the design.',
                    ],
                    pair: [
                        'avoid' => 'One uplink shared by every device on a floor.',
                        'prefer' => 'Two uplinks from the access switch to the core.',
                    ],
                    tip: 'A star topology fails one device at a time; a ring fault can split the network.',
                    glossary: [
                        'Topology' => 'The shape of the links between network devices.',
                        'Uplink' => 'The link that connects a smaller network to a larger one.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'osi-model-and-tcp-ip-suite',
                title: 'OSI & TCP/IP Models',
                lessonTitle: 'The OSI Model and the TCP/IP Protocol Suite',
                description: 'Use layered models to locate faults and explain encapsulation.',
                subject: 'Computer Networking',
                category: 'network-addressing',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Layers turn a mess into a checklist',
                introParagraph: 'Network problems can involve cabling, addressing, routing, ports, or application code. Layered models give you a shared vocabulary and a systematic order for narrowing the fault.',
                imageSrc: '/images/lessons/networking/osi-tcp-ip.svg',
                imageAlt: 'Diagram mapping the seven OSI layers to the four-layer TCP/IP suite',
                imageCaption: 'Each layer adds its own header and solves a narrower problem.',
                sections: [
                    [
                        'heading' => 'Seven layers as a troubleshooting map',
                        'body' => 'The physical layer moves bits; the data link layer frames them on a local medium; the network layer routes packets between networks; the transport layer provides end-to-end delivery; and the upper layers handle sessions, representation, and application logic. When someone says a problem is at Layer 2, they mean switching or framing.',
                    ],
                    [
                        'heading' => 'Encapsulation and PDUs',
                        'body' => 'Each layer wraps the data from the layer above with its own header. Application data becomes a transport segment or datagram, then a network packet, then a link-layer frame, then bits on the medium. The maximum transmission unit limits packet size; fragmentation or path MTU discovery handles larger payloads.',
                    ],
                    [
                        'heading' => 'Mapping OSI to TCP/IP',
                        'body' => 'The TCP/IP suite has four practical layers: application, transport, internet, and link. HTTP and DNS live at the application layer, TCP and UDP at transport, IP and ICMP at internet, and Ethernet or Wi-Fi at the link layer. The OSI model is still useful because it separates concerns that TCP/IP often groups together.',
                    ],
                ],
                callout: 'Layers are a diagnostic tool, not a law of physics.',
                objectives: ['Name the OSI layers and their responsibilities', 'Explain encapsulation and protocol data units', 'Map common protocols to the TCP/IP suite'],
                takeaways: ['Layering lets you isolate a fault before changing configuration.', 'Encapsulation adds headers as data moves down the stack.', 'The TCP/IP model is the practical model; OSI is the teaching model.'],
                basicPairs: [
                    ['At which OSI layer does a router primarily operate?', 'The network layer, Layer 3, where IP addressing and routing decisions happen.'],
                    ['What is encapsulation?', 'Wrapping data with protocol headers as it moves down the stack, so each layer can do its job.'],
                    ['Which TCP/IP layer contains TCP and UDP?', 'The transport layer.'],
                    ['What does MTU mean?', 'Maximum transmission unit: the largest packet payload a link can carry without fragmentation.'],
                ],
                mcq: [
                    'front' => 'At which OSI layer does a router primarily operate?',
                    'correct' => 'Network layer (Layer 3)',
                    'distractors' => ['Data link layer (Layer 2)', 'Transport layer (Layer 4)'],
                    'explanation' => 'Routers forward packets based on IP network information at Layer 3.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the headers on one packet', 'One request → 5 headers, about 60 bytes before the data', 'Each layer adds its own header'],
                    steps: [
                        'Name the layer that owns the problem.',
                        'Follow one packet down the stack and back.',
                        'Match each device to the layer it works at.',
                        'Use the layer names in every ticket.',
                    ],
                    pair: [
                        'avoid' => 'A router described as a Layer 2 device.',
                        'prefer' => 'A router named as a Layer 3 device.',
                    ],
                    tip: 'If a ping works and a browser fails, the problem is above Layer 3.',
                    glossary: [
                        'Encapsulation' => 'One layer wrapping the data of the layer above it.',
                        'Layer 3' => 'The network layer, where IP addresses are used.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'ethernet-switching-and-arp',
                title: 'Ethernet, Switching & ARP',
                lessonTitle: 'Ethernet Frames, MAC Learning, and ARP',
                description: 'Understand how frames move inside a local network.',
                subject: 'Computer Networking',
                category: 'network-addressing',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Inside the local network, MAC addresses rule',
                introParagraph: 'IP gets a packet to the right network, but Ethernet gets it to the right port. Switches build a forwarding table from source addresses, and ARP connects an IP address to the MAC address that will receive the frame.',
                imageSrc: '/images/lessons/networking/ethernet-switching-arp.svg',
                imageAlt: 'Diagram of Ethernet frame fields, switch MAC learning, and ARP request and reply',
                imageCaption: 'Switches learn from source MAC addresses; ARP resolves the next-hop destination.',
                sections: [
                    [
                        'heading' => 'Ethernet frames and MAC addresses',
                        'body' => 'A frame carries destination and source MAC addresses, an EtherType that identifies the payload protocol, the payload, and a frame check sequence. Unicast targets one port, broadcast reaches everyone in the broadcast domain, and multicast targets a group. MAC addresses are link-local; they do not survive a router hop.',
                    ],
                    [
                        'heading' => 'Switches learn and forward',
                        'body' => 'A switch records the source MAC and ingress port in its MAC address table. Known unicast is forwarded only to the learned port; unknown unicast, broadcast, and multicast are flooded within the VLAN. Spanning Tree Protocol blocks redundant paths so frames do not loop forever.',
                    ],
                    [
                        'heading' => 'ARP resolves IP to MAC',
                        'body' => 'When a host needs to send to an IP on the local subnet, it broadcasts an ARP request and receives a unicast reply. The result is cached for a short time. ARP has no authentication, so ARP spoofing can redirect traffic; dynamic ARP inspection and segmentation mitigate it.',
                    ],
                ],
                callout: 'A switch forwards frames; a router moves packets between networks.',
                objectives: ['Identify the fields of an Ethernet frame', 'Explain MAC learning and flooding behaviour', 'Describe the ARP request and reply process'],
                takeaways: ['MAC addresses are used within a link-local broadcast domain.', 'Switches flood unknown destinations until they learn the port.', 'ARP maps next-hop IP addresses to MAC addresses and is unauthenticated.'],
                basicPairs: [
                    ['What does a switch do with an unknown unicast frame?', 'It floods the frame out every port in the VLAN except the ingress port, then learns the source MAC.'],
                    ['What is the purpose of ARP?', 'To resolve a local IPv4 address to the MAC address needed to build the Ethernet frame.'],
                    ['Why do MAC addresses not cross a router?', 'They are link-local identifiers; each hop builds a new frame with the next hop\'s MAC address.'],
                    ['What does Spanning Tree Protocol prevent?', 'Layer 2 forwarding loops caused by redundant switch paths.'],
                ],
                mcq: [
                    'front' => 'What does a switch do with an unknown unicast frame?',
                    'correct' => 'Floods it within the VLAN except the ingress port',
                    'distractors' => ['Drops it immediately', 'Sends it to the default gateway'],
                    'explanation' => 'The switch floods unknown destinations to find the host, then learns its location.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the broadcast domain before you grow it', '1 switch with 48 ports → 48 hosts in one domain', '4 switches trunked → the same domain unless you add VLANs'],
                    steps: [
                        'Read the MAC table before you capture traffic.',
                        'Check the ARP cache for the target address.',
                        'Watch the first frame flood, then the learned path.',
                        'Confirm the VLAN on both ends of the trunk.',
                    ],
                    pair: [
                        'avoid' => 'A static ARP entry added to hide a problem.',
                        'prefer' => 'A check of the MAC table and the ARP cache first.',
                    ],
                    tip: 'An unknown destination floods once; a wrong ARP entry keeps sending to the wrong port.',
                    glossary: [
                        'ARP' => 'The protocol that maps an IP address to a MAC address.',
                        'Broadcast domain' => 'The set of devices that receive a broadcast frame.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'ipv4-addressing-and-subnetting',
                title: 'IPv4 Addressing & Subnetting',
                lessonTitle: 'IPv4 Addressing, CIDR, and Subnetting',
                description: 'Calculate networks, hosts, and ranges without guessing.',
                subject: 'Computer Networking',
                category: 'network-addressing',
                estimatedMinutes: 38,
                lessonMinutes: 24,
                introHeading: 'Subnetting is arithmetic with consequences',
                introParagraph: 'An IPv4 address is 32 bits split into a network portion and a host portion. The mask decides the split, and that decision determines which addresses can talk directly and which need a router.',
                imageSrc: '/images/lessons/networking/ipv4-subnetting.svg',
                imageAlt: 'Diagram of an IPv4 address split into network and host bits with CIDR subnet examples',
                imageCaption: 'The prefix length defines the network; the remaining bits define usable hosts.',
                sections: [
                    [
                        'heading' => 'Address structure and special ranges',
                        'body' => 'Each IPv4 address has four octets. Private ranges are 10.0.0.0/8, 172.16.0.0/12, and 192.168.0.0/16. Loopback is 127.0.0.0/8, and 169.254.0.0/16 is link-local. The network address identifies the subnet and the broadcast address reaches every host; neither is assignable to a normal host.',
                    ],
                    [
                        'heading' => 'Masks, CIDR, and subnet math',
                        'body' => 'CIDR notation records the number of network bits, such as /24. The block size is 256 minus the mask octet value. Usable hosts equal 2 to the power of host bits minus two. A /27 leaves five host bits, giving 32 addresses, 30 usable hosts, and blocks that advance by 32.',
                    ],
                    [
                        'heading' => 'VLSM and address planning',
                        'body' => 'Variable-length subnet masking allocates different prefix sizes to different needs. Plan from the largest subnet down, keep ranges non-overlapping, reserve growth, and document the allocation. Poor summarisation creates routing complexity that outlives the original project.',
                    ],
                ],
                callout: 'Subnetting is arithmetic plus documentation; skip the documentation and you will redo the arithmetic.',
                objectives: ['Convert between IPv4 notation, binary, and CIDR', 'Calculate network, broadcast, and usable host ranges', 'Allocate subnets with VLSM without overlap'],
                takeaways: ['The prefix length defines the network boundary.', 'A /24 has 254 usable hosts; a /27 has 30.', 'Plan subnets from largest to smallest and document them.'],
                basicPairs: [
                    ['How many usable hosts does a /27 provide?', '30: 32 total addresses minus the network and broadcast addresses.'],
                    ['Which IPv4 ranges are private?', '10.0.0.0/8, 172.16.0.0/12, and 192.168.0.0/16.'],
                    ['What is the network address of 192.168.1.130/26?', '192.168.1.128, because /26 blocks advance by 64.'],
                    ['Why is VLSM useful?', 'It lets each subnet use only the addresses it needs, reducing waste and improving summarisation.'],
                ],
                mcq: [
                    'front' => 'How many usable host addresses does a /27 subnet provide?',
                    'correct' => '30',
                    'distractors' => ['32', '14'],
                    'explanation' => 'A /27 has 32 addresses; subtract the network and broadcast addresses to get 30 usable hosts.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the addresses before you subnet', 'A /24 → 256 addresses and 254 usable hosts', 'A /27 → 32 addresses and 30 usable hosts'],
                    steps: [
                        'Write the address and the prefix in binary.',
                        'Find the network and broadcast addresses.',
                        'Count the usable hosts between them.',
                        'Check the gateway sits inside the same subnet.',
                    ],
                    pair: [
                        'avoid' => 'A host address reused by two devices on one subnet.',
                        'prefer' => 'One documented range per subnet with a fixed gateway.',
                    ],
                    tip: 'The network and broadcast addresses are never host addresses.',
                    glossary: [
                        'CIDR' => 'An address plus a prefix length, such as 10.0.0.0/24.',
                        'Subnet mask' => 'The bits that separate the network part from the host part.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'ipv6-and-dual-stack',
                title: 'IPv6 & Dual Stack',
                lessonTitle: 'IPv6 Addressing, SLAAC, and Dual-Stack Transition',
                description: 'Read, plan, and troubleshoot IPv6 networks.',
                subject: 'Computer Networking',
                category: 'network-addressing',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'IPv6 is not just a longer IPv4 address',
                introParagraph: 'IPv6 expands the address space and changes how hosts discover routers and addresses. It removes broadcast and NAT from the default design, which shifts responsibility to firewalls and explicit policy.',
                imageSrc: '/images/lessons/networking/ipv6-dual-stack.svg',
                imageAlt: 'Diagram of IPv6 address types, SLAAC discovery, and dual-stack operation',
                imageCaption: 'Neighbour Discovery replaces ARP, and routers advertise prefixes for SLAAC.',
                sections: [
                    [
                        'heading' => '128-bit addressing and notation',
                        'body' => 'IPv6 uses eight hexadecimal groups of 16 bits. Leading zeros in a group can be dropped, and one run of zero groups can be replaced by a double colon. A /64 is the standard LAN prefix. Global unicast addresses typically begin with 2000::/3, link-local addresses with fe80::/10, and ::1 is loopback.',
                    ],
                    [
                        'heading' => 'Address types and autoconfiguration',
                        'body' => 'Unicast addresses identify one interface, multicast replaces broadcast, and anycast delivers to the nearest member of a group. Router advertisements provide the prefix and default gateway. SLAAC lets a host form its own address from the advertised prefix; DHCPv6 can supply additional options. Neighbour Discovery resolves link-layer addresses instead of ARP.',
                    ],
                    [
                        'heading' => 'Dual stack and transition',
                        'body' => 'Most organisations run IPv4 and IPv6 together, preferring IPv6 when both endpoints support it. Tunnelling and translation technologies connect islands, but they add complexity and failure modes. Firewall rules must be written for IPv6 separately; an allowlist on IPv4 does not protect the IPv6 path.',
                    ],
                ],
                callout: 'IPv6 does not remove the need for a firewall; it removes the NAT safety blanket.',
                objectives: ['Read and compress IPv6 addresses', 'Identify global unicast, link-local, multicast, and loopback addresses', 'Explain SLAAC, neighbour discovery, and dual-stack behaviour'],
                takeaways: ['IPv6 addresses are 128 bits with standardised /64 LANs.', 'SLAAC and router advertisements replace DHCP for basic addressing.', 'IPv6 security policy must be explicit, not inherited from IPv4 NAT.'],
                basicPairs: [
                    ['Which IPv6 address is link-local?', 'Any address in fe80::/10, typically formed per interface and never routed beyond the local link.'],
                    ['What replaces ARP in IPv6?', 'Neighbour Discovery, part of ICMPv6, which resolves link-layer addresses and checks reachability.'],
                    ['How many times may :: appear in a valid IPv6 address?', 'At most once, because otherwise the number of zero groups would be ambiguous.'],
                    ['What does dual stack mean?', 'Running IPv4 and IPv6 simultaneously on the same host or network, preferring IPv6 when available.'],
                ],
                mcq: [
                    'front' => 'Which address is link-local?',
                    'correct' => 'fe80::1',
                    'distractors' => ['2001:db8::1', '::1'],
                    'explanation' => 'Link-local IPv6 addresses live in fe80::/10 and are not routed off the local link.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the addresses in one /64', 'One /64 → 18,446,744,073,709,551,616 addresses', 'A /48 site can hold 65,536 such subnets'],
                    steps: [
                        'Check whether the host has a link-local address.',
                        'Read the prefix the router advertises.',
                        'Keep both stacks while you migrate.',
                        'Choose DHCPv6 or SLAAC by policy, not by accident.',
                    ],
                    pair: [
                        'avoid' => 'IPv6 addresses written from memory without a test.',
                        'prefer' => 'An address checked with a ping6 or a socket tool.',
                    ],
                    tip: 'A link-local address in fe80::/10 never leaves its own link.',
                    glossary: [
                        'SLAAC' => 'A host building its own address from a router advertisement.',
                        'Dual stack' => 'Running IPv4 and IPv6 on the same interface.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'routing-fundamentals',
                title: 'Routing Fundamentals',
                lessonTitle: 'Routing Tables, Static Routes, and Dynamic Protocols',
                description: 'Follow a packet across networks and choose the right route.',
                subject: 'Computer Networking',
                category: 'network-addressing',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Every router asks the same question',
                introParagraph: 'A router receives a packet and looks up the destination in its routing table. The answer is the most specific matching route, not necessarily the one an engineer finds most intuitive.',
                imageSrc: '/images/lessons/networking/routing-fundamentals.svg',
                imageAlt: 'Diagram of longest-prefix match, static routes, OSPF, and BGP domains',
                imageCaption: 'Routers select the longest matching prefix, then the best path within that prefix.',
                sections: [
                    [
                        'heading' => 'The routing decision',
                        'body' => 'A route has a destination prefix, a next hop, and a metric. The router chooses the longest prefix that matches the destination, then the lowest administrative distance among sources, then the best metric within that source. A default route 0.0.0.0/0 matches everything and is used only when no more specific route exists.',
                    ],
                    [
                        'heading' => 'Static versus dynamic routing',
                        'body' => 'Static routes are predictable and simple for small, stable networks, but they do not adapt to failures. OSPF is a link-state interior gateway protocol that floods topology information and computes shortest paths. BGP is a path-vector protocol that exchanges routes between autonomous systems and carries policy as well as reachability.',
                    ],
                    [
                        'heading' => 'TTL, traceroute, and asymmetric paths',
                        'body' => 'Each router decrements the time-to-live field; when it reaches zero, the router returns an ICMP time-exceeded message. Traceroute uses that behaviour to reveal the path. Forward and return paths can differ, so a traceroute shows only one direction and may not match the flow carrying the application.',
                    ],
                ],
                callout: 'Routers choose the most specific route, not the one that looks best on a diagram.',
                objectives: ['Explain longest-prefix match and default routes', 'Compare static, OSPF, and BGP routing', 'Interpret traceroute output and asymmetric paths'],
                takeaways: ['Longest-prefix match wins before metric comparison.', 'Dynamic protocols trade configuration effort for adaptability.', 'Traceroute shows one direction of a path, not the whole flow.'],
                basicPairs: [
                    ['Which route wins when 10.0.0.0/16 and 10.1.0.0/24 both match?', 'The /24 route, because it is the longest matching prefix.'],
                    ['What is the role of a default route?', 'It matches destinations with no more specific route and forwards them to a chosen next hop.'],
                    ['What kind of protocol is BGP?', 'A path-vector exterior gateway protocol used to exchange routes between autonomous systems.'],
                    ['Why might a traceroute not show the actual return path?', 'It traces the forward path only; return traffic can use a different set of routers.'],
                ],
                mcq: [
                    'front' => 'Which route wins when 10.0.0.0/16 and 10.1.0.0/24 both match?',
                    'correct' => '10.1.0.0/24',
                    'distractors' => ['10.0.0.0/16', 'The route with the higher metric'],
                    'explanation' => 'Longest-prefix match is evaluated before metric or administrative distance.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the routes before you add one', '10,000 routes in a table → the longest prefix wins', 'One default route covers the rest'],
                    steps: [
                        'Read the routing table before you change it.',
                        'Compare the prefix length, then the metric.',
                        'Add a static route only for a fixed destination.',
                        'Check the return path on both ends.',
                    ],
                    pair: [
                        'avoid' => 'A route added on one side only.',
                        'prefer' => 'A route pair checked in both directions.',
                    ],
                    tip: 'A packet can leave and never return; always check the reverse path.',
                    glossary: [
                        'Longest-prefix match' => 'The route with the most specific network wins.',
                        'Default route' => 'The route used when no other route matches.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'vlans-and-inter-vlan-routing',
                title: 'VLANs & Inter-VLAN Routing',
                lessonTitle: 'VLANs, 802.1Q Trunking, and Inter-VLAN Routing',
                description: 'Segment broadcast domains and route between them deliberately.',
                subject: 'Computer Networking',
                category: 'network-protocols',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'One switch, several logical networks',
                introParagraph: 'VLANs let one physical switch carry multiple broadcast domains. Hosts in different VLANs cannot talk at Layer 2, so communication between them must pass through a router or Layer 3 switch.',
                imageSrc: '/images/lessons/networking/vlans-trunking.svg',
                imageAlt: 'Diagram of access ports, 802.1Q trunk tags, and inter-VLAN routing',
                imageCaption: 'Access ports belong to one VLAN; trunk ports carry many tagged VLANs.',
                sections: [
                    [
                        'heading' => 'VLANs as logical switches',
                        'body' => 'Each VLAN is its own broadcast domain. Access ports assign untagged traffic to one VLAN, which is typical for endpoint devices. Separating voice and data, or guests and employees, reduces broadcast noise and gives policy a boundary. A VLAN is not a security control on its own.',
                    ],
                    [
                        'heading' => 'Trunking with 802.1Q',
                        'body' => 'A trunk carries frames from multiple VLANs and inserts a tag identifying the VLAN. The native VLAN is sent untagged, so both ends must agree on it. Restrict allowed VLANs on trunks and prune unused ones. A trunk misconfiguration can splice two networks together or create a loop.',
                    ],
                    [
                        'heading' => 'Inter-VLAN routing',
                        'body' => 'Router-on-a-stick uses one physical link with subinterfaces, one per VLAN. A Layer 3 switch uses switched virtual interfaces and routes internally at higher throughput. In either design, ACLs or firewall rules control which VLANs may reach which services.',
                    ],
                ],
                callout: 'VLANs separate broadcast domains; they do not provide security by themselves.',
                objectives: ['Explain access ports and VLAN broadcast domains', 'Configure and verify 802.1Q trunking', 'Compare router-on-a-stick with Layer 3 switching'],
                takeaways: ['Access ports carry one VLAN; trunks carry many tagged VLANs.', 'The native VLAN must match on both ends of a trunk.', 'Inter-VLAN traffic requires routing and explicit policy.'],
                basicPairs: [
                    ['What does an 802.1Q tag add to an Ethernet frame?', 'A VLAN identifier and priority information, inserted after the source MAC address.'],
                    ['What is the native VLAN?', 'The VLAN whose traffic is sent untagged on an 802.1Q trunk; both ends must agree on it.'],
                    ['How does router-on-a-stick route between VLANs?', 'It uses one physical link with 802.1Q subinterfaces, one per VLAN, each acting as a default gateway.'],
                    ['Why are VLANs not sufficient for security?', 'They only separate broadcast domains; traffic can still be routed between them unless ACLs or firewall policy block it.'],
                ],
                mcq: [
                    'front' => 'What does an 802.1Q tag add to an Ethernet frame?',
                    'correct' => 'A VLAN identifier',
                    'distractors' => ['A MAC address rewrite', 'An IP address'],
                    'explanation' => 'The tag identifies which VLAN the frame belongs to on a trunk.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the broadcast domains before you tag', '48 ports split into 4 VLANs → 4 broadcast domains', 'One trunk carries all 4 tags on one link'],
                    steps: [
                        'List the VLANs and their subnets.',
                        'Configure each access port with one VLAN.',
                        'Allow only the needed VLANs on the trunk.',
                        'Route between VLANs at one controlled point.',
                    ],
                    pair: [
                        'avoid' => 'Every VLAN allowed on every trunk by default.',
                        'prefer' => 'Only the VLANs that must cross the trunk allowed.',
                    ],
                    tip: 'If a host cannot reach its gateway, check the access VLAN before anything else.',
                    glossary: [
                        'Trunk' => 'A link that carries frames for more than one VLAN.',
                        'Access port' => 'A switch port that carries one VLAN to one device.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'tcp-udp-and-ports',
                title: 'TCP, UDP & Ports',
                lessonTitle: 'Transport Layer: TCP, UDP, Ports, and Sockets',
                description: 'Understand reliability, flow control, and application multiplexing.',
                subject: 'Computer Networking',
                category: 'network-protocols',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'The transport layer makes applications possible',
                introParagraph: 'IP delivers packets to a host, not to a program. Ports identify the application, and TCP or UDP decides what guarantees that application gets.',
                imageSrc: '/images/lessons/networking/tcp-udp-ports.svg',
                imageAlt: 'Diagram of the TCP handshake, sequence numbers, windows, and UDP port multiplexing',
                imageCaption: 'TCP adds reliability and ordering; UDP keeps the datagram model simple.',
                sections: [
                    [
                        'heading' => 'TCP connection lifecycle',
                        'body' => 'A TCP connection begins with a SYN, SYN-ACK, ACK handshake. Sequence numbers allow the receiver to reorder and detect missing data; acknowledgements confirm what arrived. Teardown uses FIN or RST. Stateful firewalls and load balancers track these states, which is why asymmetric paths can break a connection.',
                    ],
                    [
                        'heading' => 'Flow control and congestion control',
                        'body' => 'The receive window tells the sender how much data the receiver can buffer. Congestion control adapts the sending rate to network conditions using slow start, congestion avoidance, and fast retransmit. Loss triggers retransmission and often a smaller congestion window, which is why packet loss degrades throughput sharply.',
                    ],
                    [
                        'heading' => 'UDP, ports, and sockets',
                        'body' => 'UDP provides datagrams without handshake, ordering, or retransmission, which suits DNS, DHCP, and low-latency media. A socket is an IP address plus a port. Well-known ports include 22 for SSH, 53 for DNS, 80 for HTTP, and 443 for HTTPS. Port numbers identify services, not trust levels.',
                    ],
                ],
                callout: 'TCP gives you reliability by hiding retransmission; UDP makes you responsible for it.',
                objectives: ['Explain the TCP handshake and connection states', 'Describe flow control and retransmission', 'Map common protocols to transport ports and sockets'],
                takeaways: ['TCP provides ordered, reliable byte streams with flow control.', 'UDP is connectionless and leaves reliability to the application.', 'Ports multiplex applications on one host; they are not security boundaries.'],
                basicPairs: [
                    ['Which transport protocol provides reliable ordered delivery?', 'TCP, using sequence numbers, acknowledgements, and retransmission.'],
                    ['What is a socket?', 'An IP address paired with a port number that identifies one endpoint of a connection.'],
                    ['Why is UDP preferred for live voice and video?', 'It avoids retransmission delays; late packets are usually less useful than timely ones.'],
                    ['What does the TCP receive window control?', 'How much unacknowledged data the sender may have in flight, preventing receiver buffer overflow.'],
                ],
                mcq: [
                    'front' => 'Which transport protocol provides reliable ordered delivery?',
                    'correct' => 'TCP',
                    'distractors' => ['UDP', 'ICMP'],
                    'explanation' => 'TCP uses sequence numbers, acknowledgements, and retransmission to provide a reliable ordered stream.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the handshake cost before you tune', 'One TCP connection → 3 packets before the first byte', 'A reused connection saves those 3 packets each time'],
                    steps: [
                        'Name the ports and the direction of the flow.',
                        'Check whether the protocol promises delivery.',
                        'Read the socket state before you restart a service.',
                        'Test with a tool that shows the handshake.',
                    ],
                    pair: [
                        'avoid' => 'A file transfer over UDP without its own checks.',
                        'prefer' => 'TCP for data that must arrive whole and in order.',
                    ],
                    tip: 'A connection refused means the host answered; a timeout means it did not.',
                    glossary: [
                        'Socket' => 'An address and port pair that identifies one connection end.',
                        'Handshake' => 'The exchange that opens a TCP connection.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'dns-dhcp-nat-and-http',
                title: 'DNS, DHCP, NAT & HTTP',
                lessonTitle: 'Core Services: DNS, DHCP, NAT, and HTTP',
                description: 'Trace the services that make a web request work.',
                subject: 'Computer Networking',
                category: 'network-protocols',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'The hidden services behind one click',
                introParagraph: 'A browser request depends on addressing, name resolution, routing, and often address translation. Understanding each service makes failures much easier to localise.',
                imageSrc: '/images/lessons/networking/dns-dhcp-nat-http.svg',
                imageAlt: 'Diagram of DNS resolution, DHCP DORA, NAT translation, and an HTTP request',
                imageCaption: 'Each service answers a different question before the web request can succeed.',
                sections: [
                    [
                        'heading' => 'DNS resolution',
                        'body' => 'A resolver checks its cache, then queries root, top-level domain, and authoritative servers as needed. Common records include A for IPv4, AAAA for IPv6, CNAME for aliases, MX for mail, and TXT for verification and policy. TTL controls caching; a low TTL speeds changes but increases query load.',
                    ],
                    [
                        'heading' => 'DHCP and NAT',
                        'body' => 'DHCP uses the DORA exchange: discover, offer, request, acknowledge. It supplies an address, mask, gateway, and DNS servers with a lease. NAT rewrites addresses at a router; PAT also rewrites ports so many internal hosts share one public address. Port forwarding publishes an internal service, while CGNAT hides subscribers behind a carrier address.',
                    ],
                    [
                        'heading' => 'HTTP and HTTPS',
                        'body' => 'HTTP is a request-response protocol with methods, headers, status codes, and optional bodies. HTTPS wraps HTTP in TLS, providing confidentiality and integrity and authenticating the server certificate. HTTP/2 multiplexes streams over one connection; HTTP/3 runs over QUIC and reduces head-of-line blocking.',
                    ],
                ],
                callout: 'When a name fails, test DNS before blaming the application.',
                objectives: ['Trace a DNS lookup and interpret common records', 'Explain DHCP DORA and NAT/PAT', 'Describe HTTP request-response and the role of TLS'],
                takeaways: ['DNS translates names into addresses and is heavily cached.', 'DHCP supplies network configuration; NAT translates addresses.', 'HTTPS secures HTTP with TLS and certificate validation.'],
                basicPairs: [
                    ['Which DNS record maps a name to an IPv6 address?', 'An AAAA record.'],
                    ['What are the four DHCP DORA steps?', 'Discover, Offer, Request, Acknowledge.'],
                    ['What is the difference between NAT and PAT?', 'NAT translates addresses; PAT also translates ports so many internal hosts can share one public address.'],
                    ['What does TLS provide for HTTPS?', 'Confidentiality, integrity, and server authentication through certificates.'],
                ],
                mcq: [
                    'front' => 'Which DNS record maps a hostname to an IPv6 address?',
                    'correct' => 'AAAA',
                    'distractors' => ['A', 'CNAME'],
                    'explanation' => 'A records map to IPv4; AAAA records map to IPv6.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the lookups before you blame the network', 'One page load → 1 DNS lookup, often more for subdomains', 'A cached answer saves the round trip'],
                    steps: [
                        'Resolve the name with dig before the browser.',
                        'Check the lease the client holds from DHCP.',
                        'Confirm the NAT rule and the return traffic.',
                        'Read the status code before the body.',
                    ],
                    pair: [
                        'avoid' => 'A DNS change reasoned about without a TTL check.',
                        'prefer' => 'A reduced TTL planned before the change.',
                    ],
                    tip: 'If dig answers and the browser does not, look at the client cache first.',
                    glossary: [
                        'TTL' => 'The time a DNS answer may be cached.',
                        'NAT' => 'Rewriting addresses so private hosts can reach the internet.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'wireless-networking',
                title: 'Wireless Networking',
                lessonTitle: 'Wi-Fi Standards, Channels, and WPA3 Security',
                description: 'Design and troubleshoot wireless that actually stays connected.',
                subject: 'Computer Networking',
                category: 'wireless-security',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'Wireless is a shared, noisy medium',
                introParagraph: 'Wi-Fi performance depends on spectrum, channel width, interference, and client behaviour. A strong signal is not the same as a good connection, and adding access points without a channel plan can make things worse.',
                imageSrc: '/images/lessons/networking/wireless-networking.svg',
                imageAlt: 'Diagram of Wi-Fi bands, channel reuse, roaming, and WPA3 security',
                imageCaption: 'Coverage, capacity, and interference must be designed together.',
                sections: [
                    [
                        'heading' => '802.11 standards and bands',
                        'body' => 'Wi-Fi 6 (802.11ax) and Wi-Fi 6E operate in 2.4, 5, and 6 GHz bands; Wi-Fi 7 adds wider channels and multi-link operation. Lower frequencies travel farther but offer fewer channels. Wider channels increase throughput but consume spectrum and increase the chance of interference. Choose width based on density, not marketing numbers.',
                    ],
                    [
                        'heading' => 'Access points, roaming, and interference',
                        'body' => 'Access points bridge wireless clients to the wired network. Overlapping coverage with non-overlapping channels supports roaming. Signal-to-noise ratio matters more than raw signal strength; microwave ovens, Bluetooth, and neighbouring networks all raise the noise floor. A site survey beats guessing access point placement.',
                    ],
                    [
                        'heading' => 'Wireless security',
                        'body' => 'WEP is broken, WPA is deprecated, and WPA2 remains common. WPA3-Personal replaces the pre-shared-key handshake with SAE, which resists offline dictionary attacks. WPA3-Enterprise uses 802.1X authentication. Guest networks should be isolated from internal resources, and management frames should be protected where supported.',
                    ],
                ],
                callout: 'Signal strength without signal quality is just a strong bad connection.',
                objectives: ['Compare Wi-Fi bands, channels, and standards', 'Plan coverage and channel reuse for roaming', 'Choose and configure WPA2 or WPA3 security'],
                takeaways: ['2.4 GHz reaches farther; 5 and 6 GHz provide more clean channels.', 'SNR and channel utilisation matter more than signal bars.', 'WPA3-Personal uses SAE and should replace WPA2-PSK where possible.'],
                basicPairs: [
                    ['Which security mode replaces WPA2-PSK with SAE?', 'WPA3-Personal, which uses Simultaneous Authentication of Equals to resist offline guessing.'],
                    ['Why is 2.4 GHz often congested?', 'It has few non-overlapping channels and is shared by many devices and neighbouring networks.'],
                    ['What does SNR measure?', 'Signal-to-noise ratio: the strength of the wanted signal relative to background noise.'],
                    ['Why can wider channels reduce performance in dense areas?', 'They consume more spectrum and overlap more neighbours, increasing contention and interference.'],
                ],
                mcq: [
                    'front' => 'Which security mode replaces WPA2-PSK with SAE?',
                    'correct' => 'WPA3-Personal',
                    'distractors' => ['WEP', 'WPA2-Enterprise'],
                    'explanation' => 'WPA3-Personal uses SAE, which resists offline dictionary attacks on the handshake.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the channel use before you add an access point', 'One 80 MHz channel in 5 GHz → most of the band in one cell', '20 MHz channels → more cells, less overlap'],
                    steps: [
                        'Survey the channels already in use.',
                        'Set the channel width from the client density.',
                        'Use WPA3 or WPA2-Enterprise where you can.',
                        'Place the access point where the signal must reach.',
                    ],
                    pair: [
                        'avoid' => 'Every access point on the same channel at full power.',
                        'prefer' => 'Non-overlapping channels with power set to the cell size.',
                    ],
                    tip: 'A weak signal is often a channel plan problem, not a radio fault.',
                    glossary: [
                        'SSID' => 'The name a wireless client sees and joins.',
                        'Roaming' => 'A client moving between access points without losing the session.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'firewalls-vpns-and-zero-trust',
                title: 'Firewalls, VPNs & Zero Trust',
                lessonTitle: 'Firewalls, VPNs, and Zero-Trust Segmentation',
                description: 'Control traffic without assuming the internal network is safe.',
                subject: 'Computer Networking',
                category: 'wireless-security',
                estimatedMinutes: 34,
                lessonMinutes: 20,
                introHeading: 'The perimeter is not a guarantee',
                introParagraph: 'Firewalls filter traffic, VPNs protect remote paths, and segmentation limits blast radius. Zero trust adds identity and continuous verification, because network location alone is a weak signal of trust.',
                imageSrc: '/images/lessons/networking/firewalls-vpns-zero-trust.svg',
                imageAlt: 'Diagram of stateful firewall rules, VPN tunnels, segmentation, and zero-trust policy',
                imageCaption: 'Policy should follow identity and least privilege, not just network location.',
                sections: [
                    [
                        'heading' => 'Firewall types and rule design',
                        'body' => 'Stateless firewalls evaluate each packet in isolation; stateful firewalls track connections and permit return traffic automatically. Next-generation firewalls add application awareness and intrusion prevention. Start with default deny, order rules from most specific to general, and review them regularly; shadowed or overly broad rules are common weaknesses.',
                    ],
                    [
                        'heading' => 'VPNs and remote access',
                        'body' => 'A site-to-site VPN connects networks through an encrypted tunnel. A client-to-site VPN grants individual devices access. IPsec and TLS-based VPNs protect confidentiality and integrity, but they do not replace authorization. Split tunnelling sends only corporate traffic through the tunnel and must be weighed against endpoint risk.',
                    ],
                    [
                        'heading' => 'Segmentation and zero trust',
                        'body' => 'Microsegmentation limits which workloads can talk to each other, reducing lateral movement after a compromise. Zero trust verifies identity, device posture, and context for every request instead of trusting a source IP. Implement it incrementally with strong authentication, least privilege, and monitoring rather than as a single product purchase.',
                    ],
                ],
                callout: 'The perimeter is a network diagram, not a security guarantee.',
                objectives: ['Compare stateless, stateful, and next-generation firewalls', 'Explain site-to-site and client-to-site VPN use cases', 'Apply least-privilege segmentation and zero-trust principles'],
                takeaways: ['Firewall rule order and default deny determine effective policy.', 'VPNs encrypt transport; they do not authorize users by themselves.', 'Zero trust replaces location-based trust with continuous verification.'],
                basicPairs: [
                    ['What is the core idea of zero trust?', 'Verify every request as if it originated from an untrusted network, using identity, device, and context rather than location alone.'],
                    ['How does a stateful firewall differ from a stateless one?', 'A stateful firewall tracks connection state and can allow return traffic automatically; a stateless firewall evaluates each packet independently.'],
                    ['What is microsegmentation?', 'Applying granular policy between workloads or services to limit lateral movement.'],
                    ['What does split tunnelling do?', 'Routes only selected traffic through the VPN while other traffic uses the local internet connection.'],
                ],
                mcq: [
                    'front' => 'What is the core idea of zero trust?',
                    'correct' => 'Verify every request as if it originated from an untrusted network',
                    'distractors' => ['Trust everything inside the corporate firewall', 'Replace all firewalls with VPNs'],
                    'explanation' => 'Zero trust removes implicit trust based on network location and verifies each request.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Count the rules before you open a port', '500 rules checked per packet → the first match wins', 'One any-any rule at the top hides all the rest'],
                    steps: [
                        'Write the flow you need in one direction.',
                        'Add the narrowest rule that allows it.',
                        'Log the rule and review its hits.',
                        'Remove the rule when the need ends.',
                    ],
                    pair: [
                        'avoid' => 'A rule that opens a whole subnet to the internet.',
                        'prefer' => 'A rule that opens one host and one port.',
                    ],
                    tip: 'A new rule at the bottom of a long list can sit behind a deny for years.',
                    glossary: [
                        'Least privilege' => 'Granting only the access the task needs.',
                        'Segmentation' => 'Splitting a network so one breach cannot reach every host.',
                    ],
                ),
            ),
            $this->topic(
                slug: 'network-troubleshooting-tools',
                title: 'Troubleshooting Toolkit',
                lessonTitle: 'Network Troubleshooting: Tools, Commands, and Method',
                description: 'Move from symptom to evidence with a repeatable process.',
                subject: 'Computer Networking',
                category: 'network-operations',
                estimatedMinutes: 32,
                lessonMinutes: 18,
                introHeading: 'Change one variable at a time',
                introParagraph: 'Troubleshooting is not guessing. Reproduce the symptom, identify the layer, gather evidence, form a hypothesis, and change one thing. A structured method finds the cause faster and leaves a record for next time.',
                imageSrc: '/images/lessons/networking/troubleshooting-tools.svg',
                imageAlt: 'Diagram of layered troubleshooting, ping, traceroute, DNS, and packet capture tools',
                imageCaption: 'Each tool answers a different question; use the narrowest one that can disprove a hypothesis.',
                sections: [
                    [
                        'heading' => 'A layered method',
                        'body' => 'Start with physical connectivity and link state, then verify addressing and routing, then transport ports, then the application. Confirm whether the failure affects one host, one subnet, one service, or everyone. Reproduce it at the same time and from the same path if possible; intermittent faults need timestamps and logs.',
                    ],
                    [
                        'heading' => 'Core commands',
                        'body' => '<code>ping</code> tests reachability and round-trip time. <code>traceroute</code> reveals forwarding hops. <code>ipconfig</code> or <code>ifconfig</code> shows addresses, masks, and gateways. <code>nslookup</code> or <code>dig</code> tests DNS. <code>ss</code> or <code>netstat</code> shows listening ports and connections. <code>curl -v</code> tests application-level responses. Use the narrowest tool that can confirm or reject your current hypothesis.',
                    ],
                    [
                        'heading' => 'Packet capture and escalation',
                        'body' => 'A capture on both ends distinguishes loss from delay and reveals retransmissions, resets, and one-sided traffic. In Wireshark, filter by host, port, or TCP flags rather than scrolling. Document the symptom, evidence, changes, and outcome. Escalate with a timeline and captures, not just a vague report that the network is slow.',
                    ],
                ],
                callout: 'Ping proves reachability at one moment, not that the application works.',
                objectives: ['Apply a layered troubleshooting sequence', 'Use ping, traceroute, DNS, socket, and HTTP tools together', 'Capture and document evidence for escalation'],
                takeaways: ['Localise the fault before changing configuration.', 'Every tool answers a specific question; do not skip layers.', 'Good documentation turns one incident into reusable knowledge.'],
                basicPairs: [
                    ['Which tool shows the path packets take across routers?', 'traceroute, by varying the TTL and reading ICMP time-exceeded replies.'],
                    ['What does ping actually test?', 'Round-trip reachability at the ICMP level; it does not prove that a TCP service is healthy.'],
                    ['Which command shows listening ports on a Linux host?', 'ss (or netstat -lnt).'],
                    ['Why capture on both ends of a connection?', 'To distinguish packet loss from application delay and see whether traffic leaves one side but never arrives at the other.'],
                ],
                mcq: [
                    'front' => 'Which tool shows the path packets take across routers?',
                    'correct' => 'traceroute',
                    'distractors' => ['ping', 'nslookup'],
                    'explanation' => 'Traceroute increments TTL to reveal each forwarding hop.',
                ],
                extraHtml: $this->contentBlocks(
                    estimate: ['Estimate the layer before you open a tool', 'One ping round trip → milliseconds on a LAN', 'A traceroute shows each hop on the path'],
                    steps: [
                        'Write the symptom and what changed last.',
                        'Test the nearest layer first.',
                        'Compare a working host with the failing one.',
                        'Record the finding in the ticket.',
                    ],
                    pair: [
                        'avoid' => 'Several settings changed at once to fix one fault.',
                        'prefer' => 'One change at a time, checked against the symptom.',
                    ],
                    tip: 'Start at the host and move outward; each step should remove one idea.',
                    glossary: [
                        'Round-trip time' => 'The time a packet needs to reach a host and return.',
                        'Hop' => 'One router on the path between two hosts.',
                    ],
                ),
            ),
        ];
    }
}
