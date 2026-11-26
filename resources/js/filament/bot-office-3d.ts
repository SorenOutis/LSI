import * as THREE from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';

export interface OfficeBotState {
    id: number;
    name: string;
    title: string | null;
    initials: string;
    avatar_url: string | null;
    is_coordinator: boolean;
    is_active: boolean;
    op_state: 'working' | 'queued' | 'sleeping' | 'error' | 'paused' | string;
    op_label: string;
    op_detail: string;
}

export interface OfficeChitchatMessage {
    id: number;
    bot_id: number | null;
    bot_name: string;
    body: string;
    posted_at_iso: string | null;
    posted_at_label: string | null;
}

export interface OfficeState {
    bots: OfficeBotState[];
    recent_chitchat: OfficeChitchatMessage[];
}

export interface OfficeCallbacks {
    onSelectBot?: (botId: number) => void;
}

export type CameraPreset = 'overview' | 'working' | 'sleeping' | 'reset';

export interface OfficeController {
    update: (state: OfficeState) => void;
    setCameraPreset: (preset: CameraPreset) => void;
    resize: () => void;
    destroy: () => void;
}

type StationKey = 'working' | 'queued' | 'sleeping' | 'attention';

interface BotActor {
    id: number;
    data: OfficeBotState;
    group: THREE.Group;
    bodyMesh: THREE.Mesh;
    headMesh: THREE.Mesh;
    ringMesh: THREE.Mesh;
    haloMesh: THREE.Mesh | null;
    nameSprite: THREE.Sprite;
    pos: THREE.Vector3;
    target: THREE.Vector3;
    wanderTimer: number;
    phaseOffset: number;
    chatTarget: THREE.Vector3 | null;
    chatUntil: number;
}

interface SpeechBubble {
    messageId: number;
    botId: number;
    botName: string;
    body: string;
    expiresAt: number;
    element: HTMLDivElement;
}

const STATION_COLORS: Record<StationKey, number> = {
    working: 0x10b981,
    queued: 0xf59e0b,
    sleeping: 0x3b82f6,
    attention: 0xf43f5e,
};

const STATION_WAYPOINTS: Record<StationKey, Array<[number, number]>> = {
    working: [
        [-6.2, 3.0],
        [-3.4, 3.0],
        [-6.2, 5.2],
        [-3.4, 5.2],
        [-4.8, 4.1],
    ],
    queued: [
        [3.3, 2.8],
        [6.1, 2.8],
        [4.7, 4.7],
        [2.6, 5.0],
        [6.3, 5.0],
    ],
    sleeping: [
        [-6.4, -2.5],
        [-3.6, -2.6],
        [-5.8, -4.8],
        [-2.8, -4.7],
        [-4.5, -3.5],
    ],
    attention: [
        [3.3, -2.5],
        [6.1, -2.5],
        [3.5, -4.8],
        [6.0, -4.8],
        [4.7, -3.6],
    ],
};

function resolveStation(opState: string): StationKey {
    if (opState === 'working') return 'working';
    if (opState === 'queued') return 'queued';
    if (opState === 'sleeping') return 'sleeping';
    return 'attention';
}

function makeZoneLabelTexture(title: string, subtitle: string, accentHex: string, isDark: boolean): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 512;
    canvas.height = 128;
    const ctx = canvas.getContext('2d');
    if (ctx) {
        ctx.fillStyle = isDark ? 'rgba(15, 23, 42, 0.82)' : 'rgba(255, 255, 255, 0.9)';
        ctx.strokeStyle = accentHex;
        ctx.lineWidth = 4;
        ctx.beginPath();
        ctx.roundRect(8, 8, 496, 112, 22);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = accentHex;
        ctx.beginPath();
        ctx.arc(44, 64, 12, 0, Math.PI * 2);
        ctx.fill();

        ctx.fillStyle = isDark ? '#f8fafc' : '#0f172a';
        ctx.font = 'bold 34px system-ui, -apple-system, sans-serif';
        ctx.fillText(title, 74, 58);

        ctx.fillStyle = isDark ? '#94a3b8' : '#475569';
        ctx.font = '500 22px system-ui, -apple-system, sans-serif';
        ctx.fillText(subtitle, 74, 94);
    }
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    return texture;
}

function makeNameplateTexture(name: string, isCoordinator: boolean, isDark: boolean): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 360;
    canvas.height = 84;
    const ctx = canvas.getContext('2d');
    if (ctx) {
        ctx.fillStyle = isDark ? 'rgba(9, 9, 11, 0.85)' : 'rgba(255, 255, 255, 0.92)';
        ctx.strokeStyle = isCoordinator ? '#f59e0b' : (isDark ? 'rgba(255,255,255,0.22)' : 'rgba(15,23,42,0.18)');
        ctx.lineWidth = isCoordinator ? 4 : 2.5;
        ctx.beginPath();
        ctx.roundRect(8, 10, 344, 64, 24);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = isDark ? '#f8fafc' : '#09090b';
        ctx.font = '600 26px system-ui, -apple-system, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        const label = isCoordinator ? `★ ${name}` : name;
        const clipped = label.length > 20 ? `${label.slice(0, 19)}…` : label;
        ctx.fillText(clipped, 180, 42);
    }
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    return texture;
}

function buildOfficeEnvironment(scene: THREE.Scene, isDark: boolean, disposables: Array<{ dispose: () => void }>): void {
    const floorGeo = new THREE.BoxGeometry(19, 0.4, 15);
    const floorMat = new THREE.MeshStandardMaterial({
        color: isDark ? 0x111827 : 0xf1f5f9,
        roughness: 0.85,
        metalness: 0.05,
    });
    const floor = new THREE.Mesh(floorGeo, floorMat);
    floor.position.set(0, -0.2, 0);
    floor.receiveShadow = true;
    scene.add(floor);
    disposables.push(floorGeo, floorMat);

    const grid = new THREE.GridHelper(18, 18, isDark ? 0x334155 : 0xcbd5e1, isDark ? 0x1e293b : 0xe2e8f0);
    grid.position.y = 0.01;
    scene.add(grid);

    // Subtle glass-style perimeter walls (back & left)
    const wallMat = new THREE.MeshStandardMaterial({
        color: isDark ? 0x1e293b : 0xe2e8f0,
        roughness: 0.7,
        metalness: 0.1,
    });
    const backWallGeo = new THREE.BoxGeometry(19, 2.2, 0.2);
    const backWall = new THREE.Mesh(backWallGeo, wallMat);
    backWall.position.set(0, 1.1, -7.4);
    backWall.receiveShadow = true;
    scene.add(backWall);

    const leftWallGeo = new THREE.BoxGeometry(0.2, 2.2, 15);
    const leftWall = new THREE.Mesh(leftWallGeo, wallMat);
    leftWall.position.set(-9.4, 1.1, 0);
    leftWall.receiveShadow = true;
    scene.add(leftWall);
    disposables.push(wallMat, backWallGeo, leftWallGeo);

    // Zone floor mats
    const zoneSpecs: Array<{
        key: StationKey;
        title: string;
        subtitle: string;
        accent: string;
        x: number;
        z: number;
        w: number;
        d: number;
    }> = [
        { key: 'working', title: 'Active Desk', subtitle: 'Tasks & live chats', accent: '#10b981', x: -4.6, z: 3.6, w: 7.4, d: 5.8 },
        { key: 'queued', title: 'Inbox & Queue', subtitle: 'Handoffs & approvals', accent: '#f59e0b', x: 4.6, z: 3.6, w: 7.4, d: 5.8 },
        { key: 'sleeping', title: 'Sleep Lounge', subtitle: 'Coffee & idle patrol', accent: '#3b82f6', x: -4.6, z: -3.6, w: 7.4, d: 5.8 },
        { key: 'attention', title: 'Alert & Paused Bay', subtitle: 'Standby & attention', accent: '#f43f5e', x: 4.6, z: -3.6, w: 7.4, d: 5.8 },
    ];

    for (const z of zoneSpecs) {
        const padGeo = new THREE.BoxGeometry(z.w, 0.04, z.d);
        const padMat = new THREE.MeshStandardMaterial({
            color: STATION_COLORS[z.key],
            transparent: true,
            opacity: isDark ? 0.13 : 0.1,
            roughness: 0.9,
        });
        const pad = new THREE.Mesh(padGeo, padMat);
        pad.position.set(z.x, 0.02, z.z);
        pad.receiveShadow = true;
        scene.add(pad);

        const labelTex = makeZoneLabelTexture(z.title, z.subtitle, z.accent, isDark);
        const labelMat = new THREE.SpriteMaterial({ map: labelTex, transparent: true, depthWrite: false });
        const labelSprite = new THREE.Sprite(labelMat);
        labelSprite.position.set(z.x, 0.35, z.z + z.d / 2 - 0.55);
        labelSprite.scale.set(3.2, 0.8, 1);
        scene.add(labelSprite);

        disposables.push(padGeo, padMat, labelTex, labelMat);
    }

    // Furniture props: Active Desk (4 desks + monitors)
    const deskTopMat = new THREE.MeshStandardMaterial({ color: isDark ? 0x334155 : 0xffffff, roughness: 0.5 });
    const legMat = new THREE.MeshStandardMaterial({ color: isDark ? 0x0f172a : 0x64748b, metalness: 0.4, roughness: 0.5 });
    const screenMat = new THREE.MeshStandardMaterial({
        color: 0x0f172a,
        emissive: 0x10b981,
        emissiveIntensity: 0.55,
    });
    const deskGeo = new THREE.BoxGeometry(1.5, 0.08, 0.8);
    const legGeo = new THREE.BoxGeometry(0.08, 0.65, 0.65);
    const screenGeo = new THREE.BoxGeometry(0.65, 0.4, 0.05);

    const deskCoords: Array<[number, number]> = [
        [-6.2, 2.3],
        [-3.4, 2.3],
        [-6.2, 4.5],
        [-3.4, 4.5],
    ];
    for (const [dx, dz] of deskCoords) {
        const top = new THREE.Mesh(deskGeo, deskTopMat);
        top.position.set(dx, 0.68, dz);
        top.castShadow = true;
        top.receiveShadow = true;
        scene.add(top);

        const legL = new THREE.Mesh(legGeo, legMat);
        legL.position.set(dx - 0.65, 0.33, dz);
        legL.castShadow = true;
        scene.add(legL);

        const legR = new THREE.Mesh(legGeo, legMat);
        legR.position.set(dx + 0.65, 0.33, dz);
        legR.castShadow = true;
        scene.add(legR);

        const monitor = new THREE.Mesh(screenGeo, screenMat);
        monitor.position.set(dx, 0.96, dz - 0.15);
        monitor.castShadow = true;
        scene.add(monitor);
    }
    disposables.push(deskTopMat, legMat, screenMat, deskGeo, legGeo, screenGeo);

    // Inbox & Queue counter
    const counterGeo = new THREE.BoxGeometry(2.6, 0.85, 0.9);
    const counterMat = new THREE.MeshStandardMaterial({ color: isDark ? 0x451a03 : 0xfef3c7, roughness: 0.6 });
    const counter = new THREE.Mesh(counterGeo, counterMat);
    counter.position.set(4.6, 0.43, 3.6);
    counter.castShadow = true;
    counter.receiveShadow = true;
    scene.add(counter);
    disposables.push(counterGeo, counterMat);

    // Sleep Lounge sofa + coffee table + plant
    const sofaGeo = new THREE.BoxGeometry(2.8, 0.55, 1.0);
    const sofaMat = new THREE.MeshStandardMaterial({ color: isDark ? 0x1e3a8a : 0x60a5fa, roughness: 0.8 });
    const sofa = new THREE.Mesh(sofaGeo, sofaMat);
    sofa.position.set(-4.8, 0.28, -5.2);
    sofa.castShadow = true;
    scene.add(sofa);

    const coffeeTableGeo = new THREE.CylinderGeometry(0.65, 0.65, 0.4, 24);
    const coffeeTableMat = new THREE.MeshStandardMaterial({ color: isDark ? 0x475569 : 0xe2e8f0, roughness: 0.4 });
    const coffeeTable = new THREE.Mesh(coffeeTableGeo, coffeeTableMat);
    coffeeTable.position.set(-4.8, 0.2, -3.5);
    coffeeTable.castShadow = true;
    scene.add(coffeeTable);

    const potGeo = new THREE.CylinderGeometry(0.3, 0.22, 0.45, 16);
    const potMat = new THREE.MeshStandardMaterial({ color: 0x9a3412, roughness: 0.7 });
    const pot = new THREE.Mesh(potGeo, potMat);
    pot.position.set(-7.6, 0.22, -5.8);
    pot.castShadow = true;
    scene.add(pot);

    const leafGeo = new THREE.DodecahedronGeometry(0.48, 0);
    const leafMat = new THREE.MeshStandardMaterial({ color: 0x16a34a, roughness: 0.8 });
    const leaves = new THREE.Mesh(leafGeo, leafMat);
    leaves.position.set(-7.6, 0.78, -5.8);
    leaves.castShadow = true;
    scene.add(leaves);
    disposables.push(sofaGeo, sofaMat, coffeeTableGeo, coffeeTableMat, potGeo, potMat, leafGeo, leafMat);

    // Alert & Paused Bay charging pads
    const padRingGeo = new THREE.CylinderGeometry(0.55, 0.6, 0.08, 24);
    const padRingMat = new THREE.MeshStandardMaterial({
        color: isDark ? 0x3f3f46 : 0xd4d4d8,
        emissive: 0xf43f5e,
        emissiveIntensity: 0.25,
    });
    for (const [px, pz] of [[3.5, -3.2], [5.8, -3.2], [3.5, -5.0], [5.8, -5.0]] as Array<[number, number]>) {
        const dock = new THREE.Mesh(padRingGeo, padRingMat);
        dock.position.set(px, 0.05, pz);
        dock.receiveShadow = true;
        scene.add(dock);
    }
    disposables.push(padRingGeo, padRingMat);
}

export function mountBotOffice3D(
    container: HTMLElement,
    initialState: OfficeState,
    callbacks: OfficeCallbacks = {},
): OfficeController {
    const isDark = document.documentElement.classList.contains('dark');
    const disposables: Array<{ dispose: () => void }> = [];

    const scene = new THREE.Scene();
    scene.background = new THREE.Color(isDark ? 0x09090b : 0xf8fafc);

    const width = Math.max(container.clientWidth, 320);
    const height = Math.max(container.clientHeight, 360);

    const camera = new THREE.PerspectiveCamera(44, width / height, 0.1, 120);
    camera.position.set(0, 14.5, 16.5);

    const renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: 'high-performance' });
    renderer.setSize(width, height);
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    renderer.domElement.style.display = 'block';
    renderer.domElement.style.width = '100%';
    renderer.domElement.style.height = '100%';

    // Clear any leftover canvas, keep overlay container
    const canvasHost = container.querySelector<HTMLElement>('[data-office-canvas]') ?? container;
    canvasHost.innerHTML = '';
    canvasHost.appendChild(renderer.domElement);

    const bubbleLayer = container.querySelector<HTMLElement>('[data-office-bubbles]');

    const controls = new OrbitControls(camera, renderer.domElement);
    controls.enableDamping = true;
    controls.dampingFactor = 0.07;
    controls.maxPolarAngle = Math.PI / 2.2;
    controls.minPolarAngle = Math.PI / 8;
    controls.minDistance = 7;
    controls.maxDistance = 30;
    controls.target.set(0, 0.4, 0);
    controls.update();

    // Lighting
    const hemi = new THREE.HemisphereLight(0xffffff, isDark ? 0x1e293b : 0xcbd5e1, isDark ? 0.9 : 1.05);
    scene.add(hemi);

    const dirLight = new THREE.DirectionalLight(0xffffff, isDark ? 1.15 : 1.3);
    dirLight.position.set(10, 18, 12);
    dirLight.castShadow = true;
    dirLight.shadow.mapSize.set(1024, 1024);
    dirLight.shadow.camera.near = 2;
    dirLight.shadow.camera.far = 50;
    dirLight.shadow.camera.left = -14;
    dirLight.shadow.camera.right = 14;
    dirLight.shadow.camera.top = 14;
    dirLight.shadow.camera.bottom = -14;
    scene.add(dirLight);

    buildOfficeEnvironment(scene, isDark, disposables);

    const actors = new Map<number, BotActor>();
    const bubbles: SpeechBubble[] = [];
    const seenMessageIds = new Set<number>();
    let firstSync = true;

    const pickWaypoint = (station: StationKey, indexSeed: number): THREE.Vector3 => {
        const list = STATION_WAYPOINTS[station];
        const [wx, wz] = list[Math.abs(indexSeed) % list.length];
        const jitterX = ((indexSeed % 3) - 1) * 0.45;
        const jitterZ = (((indexSeed >> 2) % 3) - 1) * 0.45;
        return new THREE.Vector3(wx + jitterX, 0, wz + jitterZ);
    };

    const createActor = (bot: OfficeBotState, idx: number): BotActor => {
        const station = resolveStation(bot.op_state);
        const color = STATION_COLORS[station];

        const group = new THREE.Group();
        group.userData = { botId: bot.id };

        const bodyGeo = new THREE.CapsuleGeometry(0.28, 0.45, 6, 12);
        const bodyMat = new THREE.MeshStandardMaterial({
            color,
            roughness: 0.35,
            metalness: 0.15,
        });
        const bodyMesh = new THREE.Mesh(bodyGeo, bodyMat);
        bodyMesh.position.y = 0.56;
        bodyMesh.castShadow = true;
        bodyMesh.userData = { botId: bot.id };
        group.add(bodyMesh);

        const headGeo = new THREE.SphereGeometry(0.24, 16, 16);
        const headMat = new THREE.MeshStandardMaterial({
            color: isDark ? 0xe2e8f0 : 0xffffff,
            roughness: 0.25,
            metalness: 0.1,
        });
        const headMesh = new THREE.Mesh(headGeo, headMat);
        headMesh.position.y = 1.15;
        headMesh.castShadow = true;
        headMesh.userData = { botId: bot.id };
        group.add(headMesh);

        // Visor
        const visorGeo = new THREE.BoxGeometry(0.32, 0.1, 0.12);
        const visorMat = new THREE.MeshStandardMaterial({
            color: 0x0f172a,
            emissive: color,
            emissiveIntensity: bot.is_active ? 0.7 : 0.1,
        });
        const visor = new THREE.Mesh(visorGeo, visorMat);
        visor.position.set(0, 1.16, 0.18);
        visor.userData = { botId: bot.id };
        group.add(visor);

        // Floor status ring
        const ringGeo = new THREE.RingGeometry(0.36, 0.46, 24);
        const ringMat = new THREE.MeshBasicMaterial({
            color,
            side: THREE.DoubleSide,
            transparent: true,
            opacity: 0.85,
        });
        const ringMesh = new THREE.Mesh(ringGeo, ringMat);
        ringMesh.rotation.x = -Math.PI / 2;
        ringMesh.position.y = 0.05;
        group.add(ringMesh);

        let haloMesh: THREE.Mesh | null = null;
        if (bot.is_coordinator) {
            const haloGeo = new THREE.TorusGeometry(0.22, 0.035, 8, 24);
            const haloMat = new THREE.MeshStandardMaterial({
                color: 0xf59e0b,
                emissive: 0xf59e0b,
                emissiveIntensity: 0.6,
            });
            haloMesh = new THREE.Mesh(haloGeo, haloMat);
            haloMesh.rotation.x = Math.PI / 2;
            haloMesh.position.y = 1.5;
            group.add(haloMesh);
            disposables.push(haloGeo, haloMat);
        }

        const nameTex = makeNameplateTexture(bot.name, bot.is_coordinator, isDark);
        const nameMat = new THREE.SpriteMaterial({ map: nameTex, transparent: true, depthWrite: false });
        const nameSprite = new THREE.Sprite(nameMat);
        nameSprite.position.set(0, 1.85, 0);
        nameSprite.scale.set(2.0, 0.46, 1);
        group.add(nameSprite);

        disposables.push(bodyGeo, bodyMat, headGeo, headMat, visorGeo, visorMat, ringGeo, ringMat, nameTex, nameMat);

        const initialPos = pickWaypoint(station, idx);
        group.position.copy(initialPos);
        scene.add(group);

        return {
            id: bot.id,
            data: bot,
            group,
            bodyMesh,
            headMesh,
            ringMesh,
            haloMesh,
            nameSprite,
            pos: initialPos.clone(),
            target: initialPos.clone(),
            wanderTimer: 2 + (idx % 5) * 1.3,
            phaseOffset: idx * 1.1,
            chatTarget: null,
            chatUntil: 0,
        };
    };

    const spawnBubble = (msg: OfficeChitchatMessage, durationMs: number): void => {
        if (!bubbleLayer || !msg.bot_id) return;
        const existingIdx = bubbles.findIndex((b) => b.botId === msg.bot_id);
        if (existingIdx !== -1) {
            bubbles[existingIdx].element.remove();
            bubbles.splice(existingIdx, 1);
        }

        const el = document.createElement('div');
        el.className =
            'pointer-events-none absolute -translate-x-1/2 -translate-y-full rounded-xl border border-gray-200 bg-white/95 px-3 py-1.5 text-xs shadow-lg backdrop-blur dark:border-white/15 dark:bg-gray-900/95 max-w-[220px] transition-opacity duration-300';
        const nameEl = document.createElement('div');
        nameEl.className = 'font-semibold text-primary-600 dark:text-primary-400 text-[10px] uppercase tracking-wide';
        nameEl.textContent = msg.bot_name;

        const bodyEl = document.createElement('div');
        bodyEl.className = 'text-gray-800 dark:text-gray-100 leading-snug';
        bodyEl.textContent = msg.body;

        el.appendChild(nameEl);
        el.appendChild(bodyEl);
        bubbleLayer.appendChild(el);

        bubbles.push({
            messageId: msg.id,
            botId: msg.bot_id,
            botName: msg.bot_name,
            body: msg.body,
            expiresAt: performance.now() + durationMs,
            element: el,
        });
    };

    const update = (state: OfficeState): void => {
        const nextIds = new Set(state.bots.map((b) => b.id));

        for (const [id, actor] of actors.entries()) {
            if (!nextIds.has(id)) {
                scene.remove(actor.group);
                actors.delete(id);
            }
        }

        state.bots.forEach((bot, idx) => {
            const existing = actors.get(bot.id);
            const station = resolveStation(bot.op_state);
            const color = STATION_COLORS[station];

            if (!existing) {
                actors.set(bot.id, createActor(bot, idx));
                return;
            }

            const prevStation = resolveStation(existing.data.op_state);
            existing.data = bot;
            (existing.bodyMesh.material as THREE.MeshStandardMaterial).color.setHex(color);
            (existing.ringMesh.material as THREE.MeshBasicMaterial).color.setHex(color);

            if (prevStation !== station && !existing.chatTarget) {
                existing.target.copy(pickWaypoint(station, idx));
            }
        });

        // Handle new chitchat messages -> walk speakers near each other & pop bubbles
        const newMessages: OfficeChitchatMessage[] = [];
        for (const msg of state.recent_chitchat ?? []) {
            if (!seenMessageIds.has(msg.id)) {
                seenMessageIds.add(msg.id);
                newMessages.push(msg);
            }
        }

        if (firstSync) {
            firstSync = false;
            const latestTwo = newMessages.slice(-2);
            const nowMs = Date.now();
            latestTwo.forEach((msg, i) => {
                const ageMs = msg.posted_at_iso ? nowMs - Date.parse(msg.posted_at_iso) : Infinity;
                if (ageMs < 10 * 60 * 1000) {
                    spawnBubble(msg, 9000 + i * 2500);
                }
            });
        } else if (newMessages.length > 0) {
            const pair = newMessages.slice(-2);
            const speakerA = pair[0]?.bot_id ? actors.get(pair[0].bot_id) : undefined;
            const speakerB = pair[1]?.bot_id ? actors.get(pair[1].bot_id) : undefined;

            if (speakerA && speakerB && speakerA.id !== speakerB.id) {
                const mid = speakerA.pos.clone().add(speakerB.pos).multiplyScalar(0.5);
                const offset = new THREE.Vector3(0.75, 0, 0);
                speakerA.chatTarget = mid.clone().sub(offset);
                speakerB.chatTarget = mid.clone().add(offset);
                const until = performance.now() + 10000;
                speakerA.chatUntil = until;
                speakerB.chatUntil = until;
            }

            pair.forEach((msg, i) => {
                spawnBubble(msg, 9500 + i * 2500);
            });
        }
    };

    const setCameraPreset = (preset: CameraPreset): void => {
        if (preset === 'working') {
            controls.target.set(-4.6, 0.5, 3.6);
            camera.position.set(-4.6, 8.5, 11.5);
        } else if (preset === 'sleeping') {
            controls.target.set(-4.6, 0.5, -3.6);
            camera.position.set(-4.6, 8.5, 4.5);
        } else {
            controls.target.set(0, 0.4, 0);
            camera.position.set(0, 14.5, 16.5);
        }
        controls.update();
    };

    // Raycasting for click-to-inspect & hover cursor
    const raycaster = new THREE.Raycaster();
    const pointer = new THREE.Vector2();
    let pointerDownPos = { x: 0, y: 0 };

    const findBotIdFromHit = (object: THREE.Object3D | null): number | null => {
        let cur: THREE.Object3D | null = object;
        while (cur) {
            if (typeof cur.userData?.botId === 'number') {
                return cur.userData.botId as number;
            }
            cur = cur.parent;
        }
        return null;
    };

    const onPointerDown = (e: PointerEvent): void => {
        pointerDownPos = { x: e.clientX, y: e.clientY };
    };

    const onPointerUp = (e: PointerEvent): void => {
        const moved = Math.hypot(e.clientX - pointerDownPos.x, e.clientY - pointerDownPos.y);
        if (moved > 6) return;

        const rect = renderer.domElement.getBoundingClientRect();
        pointer.x = ((e.clientX - rect.left) / rect.width) * 2 - 1;
        pointer.y = -((e.clientY - rect.top) / rect.height) * 2 + 1;
        raycaster.setFromCamera(pointer, camera);

        const hits = raycaster.intersectObjects(Array.from(actors.values()).map((a) => a.group), true);
        if (hits.length > 0) {
            const botId = findBotIdFromHit(hits[0].object);
            if (botId !== null) {
                callbacks.onSelectBot?.(botId);
            }
        }
    };

    const onPointerMove = (e: PointerEvent): void => {
        const rect = renderer.domElement.getBoundingClientRect();
        pointer.x = ((e.clientX - rect.left) / rect.width) * 2 - 1;
        pointer.y = -((e.clientY - rect.top) / rect.height) * 2 + 1;
        raycaster.setFromCamera(pointer, camera);

        const hits = raycaster.intersectObjects(Array.from(actors.values()).map((a) => a.group), true);
        renderer.domElement.style.cursor = hits.length > 0 ? 'pointer' : 'grab';
    };

    renderer.domElement.addEventListener('pointerdown', onPointerDown);
    renderer.domElement.addEventListener('pointerup', onPointerUp);
    renderer.domElement.addEventListener('pointermove', onPointerMove);

    const resize = (): void => {
        const w = Math.max(container.clientWidth, 320);
        const h = Math.max(container.clientHeight, 360);
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
        renderer.setSize(w, h);
    };

    const resizeObserver = new ResizeObserver(() => resize());
    resizeObserver.observe(container);

    // Animation loop
    let rafId = 0;
    let prevTime = performance.now();
    const projVec = new THREE.Vector3();

    const animate = (now: number): void => {
        rafId = requestAnimationFrame(animate);
        const dt = Math.min((now - prevTime) / 1000, 0.1);
        prevTime = now;
        const elapsed = now / 1000;

        let idx = 0;
        for (const actor of actors.values()) {
            const station = resolveStation(actor.data.op_state);

            if (actor.chatTarget && now > actor.chatUntil) {
                actor.chatTarget = null;
                actor.target.copy(pickWaypoint(station, idx + Math.floor(elapsed)));
            }

            if (!actor.chatTarget && actor.data.is_active && (station === 'sleeping' || station === 'queued')) {
                actor.wanderTimer -= dt;
                if (actor.wanderTimer <= 0) {
                    actor.wanderTimer = 4.5 + ((idx * 1.7) % 4);
                    const list = STATION_WAYPOINTS[station];
                    const nextIdx = Math.floor(Math.random() * list.length);
                    actor.target.copy(pickWaypoint(station, nextIdx));
                }
            }

            const dest = actor.chatTarget ?? actor.target;
            const diff = dest.clone().sub(actor.pos);
            diff.y = 0;
            const dist = diff.length();

            if (dist > 0.05) {
                const step = Math.min(dist, dt * 2.2);
                diff.normalize();
                actor.pos.addScaledVector(diff, step);
                actor.group.position.x = actor.pos.x;
                actor.group.position.z = actor.pos.z;

                const targetAngle = Math.atan2(diff.x, diff.z);
                actor.group.rotation.y = targetAngle;
                actor.group.position.y = Math.abs(Math.sin(elapsed * 8 + actor.phaseOffset)) * 0.07;
            } else {
                actor.group.position.y =
                    station === 'working'
                        ? Math.sin(elapsed * 2.4 + actor.phaseOffset) * 0.025
                        : 0;
            }

            if (actor.haloMesh) {
                actor.haloMesh.position.y = 1.5 + Math.sin(elapsed * 2 + actor.phaseOffset) * 0.04;
            }

            idx++;
        }

        // Project 3D speech bubbles onto 2D overlay
        const canvasW = renderer.domElement.clientWidth;
        const canvasH = renderer.domElement.clientHeight;
        for (let i = bubbles.length - 1; i >= 0; i--) {
            const b = bubbles[i];
            if (now >= b.expiresAt) {
                b.element.remove();
                bubbles.splice(i, 1);
                continue;
            }

            const actor = actors.get(b.botId);
            if (!actor) {
                b.element.style.opacity = '0';
                continue;
            }

            projVec.set(actor.group.position.x, actor.group.position.y + 2.25, actor.group.position.z);
            projVec.project(camera);

            if (projVec.z > 1) {
                b.element.style.opacity = '0';
                continue;
            }

            const x = (projVec.x * 0.5 + 0.5) * canvasW;
            const y = (-projVec.y * 0.5 + 0.5) * canvasH;
            b.element.style.left = `${x}px`;
            b.element.style.top = `${y}px`;
            b.element.style.opacity = '1';
        }

        controls.update();
        renderer.render(scene, camera);
    };

    update(initialState);
    rafId = requestAnimationFrame(animate);

    const destroy = (): void => {
        cancelAnimationFrame(rafId);
        resizeObserver.disconnect();
        renderer.domElement.removeEventListener('pointerdown', onPointerDown);
        renderer.domElement.removeEventListener('pointerup', onPointerUp);
        renderer.domElement.removeEventListener('pointermove', onPointerMove);
        controls.dispose();
        for (const b of bubbles) {
            b.element.remove();
        }
        bubbles.length = 0;
        for (const d of disposables) {
            d.dispose();
        }
        renderer.dispose();
    };

    return { update, setCameraPreset, resize, destroy };
}

declare global {
    interface Window {
        BotOffice3D?: {
            mount: typeof mountBotOffice3D;
        };
    }
}

window.BotOffice3D = {
    mount: mountBotOffice3D,
};
