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

export type CameraPreset = 'overview' | 'offices' | 'commons' | 'recreation' | 'reset';

export interface OfficeController {
    update: (state: OfficeState) => void;
    setCameraPreset: (preset: CameraPreset) => void;
    resize: () => void;
    destroy: () => void;
}

type IdleActivity = 'desk' | 'coffee' | 'gaming' | 'nap' | 'socialize';

interface AmenitySpot {
    id: string;
    activity: IdleActivity;
    pos: THREE.Vector3;
    lookAt: THREE.Vector3;
    occupiedBy: number | null;
}

interface OfficeSlot {
    index: number;
    center: THREE.Vector3;
    seatPos: THREE.Vector3;
    lookAt: THREE.Vector3;
    group: THREE.Group;
    signSprite: THREE.Sprite | null;
    signMat: THREE.SpriteMaterial | null;
    monitorMat: THREE.MeshStandardMaterial;
}

interface BotActor {
    id: number;
    data: OfficeBotState;
    officeIndex: number;
    group: THREE.Group;
    bodyMesh: THREE.Mesh;
    headMesh: THREE.Mesh;
    ringMesh: THREE.Mesh;
    haloMesh: THREE.Mesh | null;
    nameSprite: THREE.Sprite;
    nameMat: THREE.SpriteMaterial;
    pos: THREE.Vector3;
    target: THREE.Vector3;
    lookAt: THREE.Vector3;
    activity: IdleActivity;
    decisionTimer: number;
    spotId: string | null;
    phaseOffset: number;
    chatTarget: THREE.Vector3 | null;
    chatLookAt: THREE.Vector3 | null;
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

const STATE_COLORS: Record<string, number> = {
    working: 0x10b981,
    queued: 0xf59e0b,
    sleeping: 0x3b82f6,
    error: 0xf43f5e,
    paused: 0x64748b,
};

const ACTIVITY_BADGE: Record<IdleActivity, string> = {
    desk: 'At desk',
    coffee: 'Coffee',
    gaming: 'Gaming',
    nap: 'Recharging',
    socialize: 'Hub',
};

function makeLabelTexture(
    title: string,
    subtitle: string,
    accentHex: string,
    isDark: boolean,
    width = 512,
    height = 128,
): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    if (ctx) {
        ctx.fillStyle = isDark ? 'rgba(15, 23, 42, 0.86)' : 'rgba(255, 255, 255, 0.94)';
        ctx.strokeStyle = accentHex;
        ctx.lineWidth = 4;
        ctx.beginPath();
        ctx.roundRect(8, 8, width - 16, height - 16, 20);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = accentHex;
        ctx.beginPath();
        ctx.arc(40, height / 2, 11, 0, Math.PI * 2);
        ctx.fill();

        ctx.fillStyle = isDark ? '#f8fafc' : '#0f172a';
        ctx.font = 'bold 30px system-ui, -apple-system, sans-serif';
        ctx.fillText(title, 66, 54);

        ctx.fillStyle = isDark ? '#94a3b8' : '#475569';
        ctx.font = '500 21px system-ui, -apple-system, sans-serif';
        ctx.fillText(subtitle, 66, 90);
    }
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    return texture;
}

function makeNameplateTexture(
    name: string,
    tag: string,
    isCoordinator: boolean,
    isDark: boolean,
): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 380;
    canvas.height = 96;
    const ctx = canvas.getContext('2d');
    if (ctx) {
        ctx.fillStyle = isDark ? 'rgba(9, 9, 11, 0.88)' : 'rgba(255, 255, 255, 0.94)';
        ctx.strokeStyle = isCoordinator ? '#f59e0b' : (isDark ? 'rgba(255,255,255,0.22)' : 'rgba(15,23,42,0.18)');
        ctx.lineWidth = isCoordinator ? 4 : 2.5;
        ctx.beginPath();
        ctx.roundRect(8, 8, 364, 80, 22);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = isDark ? '#f8fafc' : '#09090b';
        ctx.font = '600 24px system-ui, -apple-system, sans-serif';
        ctx.textAlign = 'center';
        const titleText = isCoordinator ? `★ ${name}` : name;
        const clipped = titleText.length > 21 ? `${titleText.slice(0, 20)}…` : titleText;
        ctx.fillText(clipped, 190, 38);

        ctx.fillStyle = isDark ? '#94a3b8' : '#475569';
        ctx.font = '500 18px system-ui, -apple-system, sans-serif';
        ctx.fillText(tag, 190, 68);
    }
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    return texture;
}

function makeOfficeSignTexture(roleName: string, isCoordinator: boolean, isDark: boolean): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 320;
    canvas.height = 72;
    const ctx = canvas.getContext('2d');
    if (ctx) {
        ctx.fillStyle = isDark ? 'rgba(15, 23, 42, 0.92)' : 'rgba(248, 250, 252, 0.96)';
        ctx.strokeStyle = isCoordinator ? '#f59e0b' : '#38bdf8';
        ctx.lineWidth = 3;
        ctx.beginPath();
        ctx.roundRect(4, 4, 312, 64, 14);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = isDark ? '#f1f5f9' : '#0f172a';
        ctx.font = '600 22px system-ui, -apple-system, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        const clipped = roleName.length > 20 ? `${roleName.slice(0, 19)}…` : roleName;
        ctx.fillText(clipped, 160, 36);
    }
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    return texture;
}

export function mountBotOffice3D(
    container: HTMLElement,
    initialState: OfficeState,
    callbacks: OfficeCallbacks = {},
): OfficeController {
    const isDark = document.documentElement.classList.contains('dark');
    const disposables: Array<{ dispose: () => void }> = [];

    const scene = new THREE.Scene();
    scene.background = new THREE.Color(isDark ? 0x09090b : 0xf1f5f9);

    const width = Math.max(container.clientWidth, 320);
    const height = Math.max(container.clientHeight, 360);

    const camera = new THREE.PerspectiveCamera(44, width / height, 0.1, 160);
    camera.position.set(0, 21, 24);

    const renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: 'high-performance' });
    renderer.setSize(width, height);
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    renderer.domElement.style.display = 'block';
    renderer.domElement.style.width = '100%';
    renderer.domElement.style.height = '100%';

    const canvasHost = container.querySelector<HTMLElement>('[data-office-canvas]') ?? container;
    canvasHost.innerHTML = '';
    canvasHost.appendChild(renderer.domElement);

    const bubbleLayer = container.querySelector<HTMLElement>('[data-office-bubbles]');

    const controls = new OrbitControls(camera, renderer.domElement);
    controls.enableDamping = true;
    controls.dampingFactor = 0.07;
    controls.maxPolarAngle = Math.PI / 2.15;
    controls.minPolarAngle = Math.PI / 10;
    controls.minDistance = 8;
    controls.maxDistance = 42;
    controls.target.set(0, 0.5, 0);
    controls.update();

    const hemi = new THREE.HemisphereLight(0xffffff, isDark ? 0x1e293b : 0xcbd5e1, isDark ? 0.95 : 1.1);
    scene.add(hemi);

    const dirLight = new THREE.DirectionalLight(0xffffff, isDark ? 1.15 : 1.3);
    dirLight.position.set(14, 24, 16);
    dirLight.castShadow = true;
    dirLight.shadow.mapSize.set(1024, 1024);
    dirLight.shadow.camera.near = 2;
    dirLight.shadow.camera.far = 70;
    dirLight.shadow.camera.left = -20;
    dirLight.shadow.camera.right = 20;
    dirLight.shadow.camera.top = 20;
    dirLight.shadow.camera.bottom = -20;
    scene.add(dirLight);

    const floorGeo = new THREE.BoxGeometry(28, 0.4, 22);
    const floorMat = new THREE.MeshStandardMaterial({
        color: isDark ? 0x111827 : 0xf8fafc,
        roughness: 0.85,
        metalness: 0.05,
    });
    const floor = new THREE.Mesh(floorGeo, floorMat);
    floor.position.set(0, -0.2, 0);
    floor.receiveShadow = true;
    scene.add(floor);
    disposables.push(floorGeo, floorMat);

    const grid = new THREE.GridHelper(28, 28, isDark ? 0x334155 : 0xcbd5e1, isDark ? 0x1e293b : 0xe2e8f0);
    grid.position.y = 0.01;
    scene.add(grid);

    const wallMat = new THREE.MeshStandardMaterial({
        color: isDark ? 0x1e293b : 0xe2e8f0,
        roughness: 0.75,
    });
    const backWallGeo = new THREE.BoxGeometry(28, 2.4, 0.22);
    const backWall = new THREE.Mesh(backWallGeo, wallMat);
    backWall.position.set(0, 1.2, -10.9);
    backWall.receiveShadow = true;
    scene.add(backWall);

    const leftWallGeo = new THREE.BoxGeometry(0.22, 2.4, 22);
    const leftWall = new THREE.Mesh(leftWallGeo, wallMat);
    leftWall.position.set(-13.9, 1.2, 0);
    leftWall.receiveShadow = true;
    scene.add(leftWall);
    disposables.push(wallMat, backWallGeo, leftWallGeo);

    const officeCoords: Array<[number, number]> = [
        [-9.6, -7.8],
        [-4.8, -7.8],
        [0.0, -7.8],
        [4.8, -7.8],
        [9.6, -7.8],
        [-9.6, -2.2],
        [-4.8, -2.2],
        [-9.6, 3.4],
        [-4.8, 3.4],
        [-9.6, 8.2],
    ];

    const officeSlots: OfficeSlot[] = [];
    const partitionMat = new THREE.MeshPhysicalMaterial({
        color: isDark ? 0x38bdf8 : 0xbae6fd,
        transparent: true,
        opacity: 0.22,
        roughness: 0.15,
    });
    const deskTopMat = new THREE.MeshStandardMaterial({ color: isDark ? 0x334155 : 0xffffff, roughness: 0.45 });
    const execDeskMat = new THREE.MeshStandardMaterial({ color: isDark ? 0x451a03 : 0xd97706, roughness: 0.4 });
    const legMat = new THREE.MeshStandardMaterial({ color: isDark ? 0x0f172a : 0x64748b, metalness: 0.35 });
    const chairMat = new THREE.MeshStandardMaterial({ color: isDark ? 0x1e293b : 0x334155, roughness: 0.7 });

    const padGeo = new THREE.BoxGeometry(4.1, 0.04, 3.7);
    const partBackGeo = new THREE.BoxGeometry(4.0, 1.15, 0.08);
    const partSideGeo = new THREE.BoxGeometry(0.08, 1.15, 3.4);
    const deskGeo = new THREE.BoxGeometry(1.8, 0.08, 0.85);
    const legGeo = new THREE.BoxGeometry(0.08, 0.65, 0.7);
    const monGeo = new THREE.BoxGeometry(0.75, 0.44, 0.05);
    const chairGeo = new THREE.BoxGeometry(0.55, 0.5, 0.55);

    disposables.push(
        partitionMat,
        deskTopMat,
        execDeskMat,
        legMat,
        chairMat,
        padGeo,
        partBackGeo,
        partSideGeo,
        deskGeo,
        legGeo,
        monGeo,
        chairGeo,
    );

    officeCoords.forEach(([ox, oz], index) => {
        const g = new THREE.Group();
        g.position.set(ox, 0, oz);

        const padMat = new THREE.MeshStandardMaterial({
            color: index === 2 ? 0xf59e0b : 0x38bdf8,
            transparent: true,
            opacity: isDark ? 0.1 : 0.08,
        });
        const pad = new THREE.Mesh(padGeo, padMat);
        pad.position.y = 0.02;
        pad.receiveShadow = true;
        g.add(pad);

        const pBack = new THREE.Mesh(partBackGeo, partitionMat);
        pBack.position.set(0, 0.58, -1.75);
        g.add(pBack);

        const pLeft = new THREE.Mesh(partSideGeo, partitionMat);
        pLeft.position.set(-2.0, 0.58, 0);
        g.add(pLeft);

        const pRight = new THREE.Mesh(partSideGeo, partitionMat);
        pRight.position.set(2.0, 0.58, 0);
        g.add(pRight);

        const top = new THREE.Mesh(deskGeo, index === 2 ? execDeskMat : deskTopMat);
        top.position.set(0, 0.68, -0.75);
        top.castShadow = true;
        top.receiveShadow = true;
        g.add(top);

        const lL = new THREE.Mesh(legGeo, legMat);
        lL.position.set(-0.78, 0.33, -0.75);
        g.add(lL);

        const lR = new THREE.Mesh(legGeo, legMat);
        lR.position.set(0.78, 0.33, -0.75);
        g.add(lR);

        const monitorMat = new THREE.MeshStandardMaterial({
            color: 0x0f172a,
            emissive: 0x3b82f6,
            emissiveIntensity: 0.45,
        });
        const monitor = new THREE.Mesh(monGeo, monitorMat);
        monitor.position.set(0, 0.98, -0.95);
        g.add(monitor);

        const chair = new THREE.Mesh(chairGeo, chairMat);
        chair.position.set(0, 0.25, 0.05);
        chair.castShadow = true;
        g.add(chair);

        scene.add(g);
        disposables.push(padMat, monitorMat);

        officeSlots.push({
            index,
            center: new THREE.Vector3(ox, 0, oz),
            seatPos: new THREE.Vector3(ox, 0, oz + 0.45),
            lookAt: new THREE.Vector3(ox, 0, oz - 1.2),
            group: g,
            signSprite: null,
            signMat: null,
            monitorMat,
        });
    });

    const amenitySpots: AmenitySpot[] = [];

    const addZoneMat = (x: number, z: number, w: number, d: number, color: number, title: string, subtitle: string, accentHex: string) => {
        const zGeo = new THREE.BoxGeometry(w, 0.04, d);
        const zMat = new THREE.MeshStandardMaterial({
            color,
            transparent: true,
            opacity: isDark ? 0.14 : 0.1,
        });
        const mesh = new THREE.Mesh(zGeo, zMat);
        mesh.position.set(x, 0.02, z);
        mesh.receiveShadow = true;
        scene.add(mesh);

        const tex = makeLabelTexture(title, subtitle, accentHex, isDark);
        const sMat = new THREE.SpriteMaterial({ map: tex, transparent: true, depthWrite: false });
        const sprite = new THREE.Sprite(sMat);
        sprite.position.set(x, 0.45, z + d / 2 - 0.45);
        sprite.scale.set(3.4, 0.85, 1);
        scene.add(sprite);

        disposables.push(zGeo, zMat, tex, sMat);
    };

    // Coffee Bar
    addZoneMat(7.5, -1.5, 8.2, 5.2, 0xf59e0b, 'Coffee Bar', 'Espresso & quick breaks', '#f59e0b');
    const barGeo = new THREE.BoxGeometry(4.2, 0.95, 1.0);
    const barMat = new THREE.MeshStandardMaterial({ color: isDark ? 0x78350f : 0xb45309, roughness: 0.55 });
    const coffeeBar = new THREE.Mesh(barGeo, barMat);
    coffeeBar.position.set(7.5, 0.48, -2.5);
    coffeeBar.castShadow = true;
    scene.add(coffeeBar);

    const espressoGeo = new THREE.BoxGeometry(0.7, 0.65, 0.55);
    const espressoMat = new THREE.MeshStandardMaterial({ color: 0x334155, metalness: 0.6, emissive: 0xf59e0b, emissiveIntensity: 0.35 });
    const espresso = new THREE.Mesh(espressoGeo, espressoMat);
    espresso.position.set(7.5, 1.28, -2.5);
    scene.add(espresso);

    const stoolGeo = new THREE.CylinderGeometry(0.26, 0.22, 0.55, 16);
    const stoolMat = new THREE.MeshStandardMaterial({ color: isDark ? 0x475569 : 0x94a3b8 });
    [-1.3, 0, 1.3].forEach((dx, i) => {
        const stool = new THREE.Mesh(stoolGeo, stoolMat);
        stool.position.set(7.5 + dx, 0.28, -1.25);
        stool.castShadow = true;
        scene.add(stool);
        amenitySpots.push({
            id: `coffee-${i}`,
            activity: 'coffee',
            pos: new THREE.Vector3(7.5 + dx, 0, -0.75),
            lookAt: new THREE.Vector3(7.5 + dx, 0, -2.5),
            occupiedBy: null,
        });
    });
    disposables.push(barGeo, barMat, espressoGeo, espressoMat, stoolGeo, stoolMat);

    // Collaboration & Briefing Hub
    addZoneMat(0.5, 5.2, 7.0, 5.2, 0x10b981, 'Collaboration Hub', 'Briefings & lounge dialogue', '#10b981');
    const hubTableGeo = new THREE.CylinderGeometry(1.35, 1.35, 0.1, 28);
    const hubTableMat = new THREE.MeshStandardMaterial({ color: isDark ? 0x1e293b : 0xffffff, roughness: 0.4 });
    const hubTable = new THREE.Mesh(hubTableGeo, hubTableMat);
    hubTable.position.set(0.5, 0.72, 5.0);
    hubTable.castShadow = true;
    scene.add(hubTable);

    const hubPedGeo = new THREE.CylinderGeometry(0.22, 0.35, 0.7, 16);
    const hubPed = new THREE.Mesh(hubPedGeo, legMat);
    hubPed.position.set(0.5, 0.35, 5.0);
    scene.add(hubPed);
    disposables.push(hubTableGeo, hubTableMat, hubPedGeo);

    [
        [-1.3, 4.3],
        [2.3, 4.3],
        [-1.3, 6.0],
        [2.3, 6.0],
    ].forEach(([dx, dz], i) => {
        amenitySpots.push({
            id: `hub-${i}`,
            activity: 'socialize',
            pos: new THREE.Vector3(0.5 + dx, 0, dz),
            lookAt: new THREE.Vector3(0.5, 0, 5.0),
            occupiedBy: null,
        });
    });

    // Gaming & Arcade Station
    addZoneMat(8.2, 4.0, 7.6, 5.0, 0x8b5cf6, 'Gaming Station', 'Console & arcade breaks', '#a855f7');
    const tvGeo = new THREE.BoxGeometry(3.2, 1.4, 0.12);
    const tvMat = new THREE.MeshStandardMaterial({ color: 0x0f172a, emissive: 0x8b5cf6, emissiveIntensity: 0.75 });
    const tv = new THREE.Mesh(tvGeo, tvMat);
    tv.position.set(8.2, 1.3, 2.1);
    tv.castShadow = true;
    scene.add(tv);

    const arcadeGeo = new THREE.BoxGeometry(0.9, 1.7, 0.75);
    const arcadeMat = new THREE.MeshStandardMaterial({ color: 0x312e81, emissive: 0xec4899, emissiveIntensity: 0.35 });
    const arcade = new THREE.Mesh(arcadeGeo, arcadeMat);
    arcade.position.set(11.1, 0.85, 2.3);
    arcade.castShadow = true;
    scene.add(arcade);

    const beanGeo = new THREE.SphereGeometry(0.42, 14, 12);
    const beanMat = new THREE.MeshStandardMaterial({ color: 0x7c3aed, roughness: 0.85 });
    [-1.4, 0, 1.4].forEach((dx, i) => {
        const bean = new THREE.Mesh(beanGeo, beanMat);
        bean.scale.set(1.1, 0.65, 1.1);
        bean.position.set(8.2 + dx, 0.26, 4.2);
        bean.castShadow = true;
        scene.add(bean);
        amenitySpots.push({
            id: `gaming-${i}`,
            activity: 'gaming',
            pos: new THREE.Vector3(8.2 + dx, 0, 4.2),
            lookAt: new THREE.Vector3(8.2 + dx * 0.4, 0, 2.1),
            occupiedBy: null,
        });
    });
    disposables.push(tvGeo, tvMat, arcadeGeo, arcadeMat, beanGeo, beanMat);

    // Nap & Recharge Lounge
    addZoneMat(8.2, 8.7, 7.6, 3.8, 0x3b82f6, 'Nap & Recharge', 'Rest pods & quiet lounge', '#3b82f6');
    const podGeo = new THREE.BoxGeometry(1.75, 0.45, 1.15);
    const podMat = new THREE.MeshStandardMaterial({ color: isDark ? 0x1e3a8a : 0x60a5fa, roughness: 0.8 });
    [-2.2, 0, 2.2].forEach((dx, i) => {
        const pod = new THREE.Mesh(podGeo, podMat);
        pod.position.set(8.2 + dx, 0.23, 8.6);
        pod.castShadow = true;
        scene.add(pod);
        amenitySpots.push({
            id: `nap-${i}`,
            activity: 'nap',
            pos: new THREE.Vector3(8.2 + dx, 0, 8.6),
            lookAt: new THREE.Vector3(8.2 + dx, 0, 7.0),
            occupiedBy: null,
        });
    });
    disposables.push(podGeo, podMat);

    // Plants
    const potGeo = new THREE.CylinderGeometry(0.32, 0.24, 0.5, 16);
    const potMat = new THREE.MeshStandardMaterial({ color: 0x9a3412, roughness: 0.7 });
    const leafGeo = new THREE.DodecahedronGeometry(0.52, 0);
    const leafMat = new THREE.MeshStandardMaterial({ color: 0x16a34a, roughness: 0.8 });
    [
        [-12.6, -9.8],
        [12.6, -9.8],
        [-3.6, 8.6],
        [12.6, 1.5],
    ].forEach(([px, pz]) => {
        const pot = new THREE.Mesh(potGeo, potMat);
        pot.position.set(px, 0.25, pz);
        pot.castShadow = true;
        scene.add(pot);

        const leaves = new THREE.Mesh(leafGeo, leafMat);
        leaves.position.set(px, 0.85, pz);
        leaves.castShadow = true;
        scene.add(leaves);
    });
    disposables.push(potGeo, potMat, leafGeo, leafMat);

    const actors = new Map<number, BotActor>();
    const bubbles: SpeechBubble[] = [];
    const seenMessageIds = new Set<number>();
    let firstSync = true;

    const releaseSpot = (actor: BotActor): void => {
        if (!actor.spotId) return;
        const spot = amenitySpots.find((s) => s.id === actor.spotId);
        if (spot && spot.occupiedBy === actor.id) {
            spot.occupiedBy = null;
        }
        actor.spotId = null;
    };

    const refreshNameplate = (actor: BotActor): void => {
        const tag =
            actor.data.op_state === 'sleeping'
                ? ACTIVITY_BADGE[actor.activity]
                : actor.data.op_label;
        const tex = makeNameplateTexture(actor.data.name, tag, actor.data.is_coordinator, isDark);
        actor.nameMat.map?.dispose();
        actor.nameMat.map = tex;
        actor.nameMat.needsUpdate = true;
    };

    const assignOfficeSign = (office: OfficeSlot, bot: OfficeBotState): void => {
        const tex = makeOfficeSignTexture(bot.name, bot.is_coordinator, isDark);
        if (office.signSprite && office.signMat) {
            office.signMat.map?.dispose();
            office.signMat.map = tex;
            office.signMat.needsUpdate = true;
            return;
        }
        const mat = new THREE.SpriteMaterial({ map: tex, transparent: true, depthWrite: false });
        const sprite = new THREE.Sprite(mat);
        sprite.position.set(0, 1.48, -1.72);
        sprite.scale.set(2.3, 0.52, 1);
        office.group.add(sprite);
        office.signSprite = sprite;
        office.signMat = mat;
        disposables.push(mat);
    };

    const pickIdleDecision = (actor: BotActor): void => {
        releaseSpot(actor);

        const choices: IdleActivity[] = ['coffee', 'gaming', 'nap', 'socialize', 'desk'];
        const choice = choices[Math.floor(Math.random() * choices.length)];

        if (choice !== 'desk') {
            const freeSpots = amenitySpots.filter((s) => s.activity === choice && s.occupiedBy === null);
            if (freeSpots.length > 0) {
                const chosen = freeSpots[Math.floor(Math.random() * freeSpots.length)];
                chosen.occupiedBy = actor.id;
                actor.spotId = chosen.id;
                actor.activity = choice;
                actor.target.copy(chosen.pos);
                actor.lookAt.copy(chosen.lookAt);
                refreshNameplate(actor);
                return;
            }
        }

        const office = officeSlots[actor.officeIndex % officeSlots.length];
        actor.activity = 'desk';
        actor.target.copy(office.seatPos);
        actor.lookAt.copy(office.lookAt);
        refreshNameplate(actor);
    };

    const createActor = (bot: OfficeBotState, idx: number): BotActor => {
        const officeIndex = bot.is_coordinator ? 2 : idx % officeSlots.length;
        const office = officeSlots[officeIndex];
        assignOfficeSign(office, bot);

        const color = STATE_COLORS[bot.op_state] ?? 0x3b82f6;
        const group = new THREE.Group();
        group.userData = { botId: bot.id };

        const bodyGeo = new THREE.CapsuleGeometry(0.28, 0.45, 6, 12);
        const bodyMat = new THREE.MeshStandardMaterial({ color, roughness: 0.35, metalness: 0.15 });
        const bodyMesh = new THREE.Mesh(bodyGeo, bodyMat);
        bodyMesh.position.y = 0.56;
        bodyMesh.castShadow = true;
        bodyMesh.userData = { botId: bot.id };
        group.add(bodyMesh);

        const headGeo = new THREE.SphereGeometry(0.24, 16, 16);
        const headMat = new THREE.MeshStandardMaterial({ color: isDark ? 0xe2e8f0 : 0xffffff, roughness: 0.25 });
        const headMesh = new THREE.Mesh(headGeo, headMat);
        headMesh.position.y = 1.15;
        headMesh.castShadow = true;
        headMesh.userData = { botId: bot.id };
        group.add(headMesh);

        const visorGeo = new THREE.BoxGeometry(0.32, 0.1, 0.12);
        const visorMat = new THREE.MeshStandardMaterial({
            color: 0x0f172a,
            emissive: color,
            emissiveIntensity: bot.is_active ? 0.75 : 0.15,
        });
        const visor = new THREE.Mesh(visorGeo, visorMat);
        visor.position.set(0, 1.16, 0.18);
        visor.userData = { botId: bot.id };
        group.add(visor);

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
                emissiveIntensity: 0.65,
            });
            haloMesh = new THREE.Mesh(haloGeo, haloMat);
            haloMesh.rotation.x = Math.PI / 2;
            haloMesh.position.y = 1.5;
            group.add(haloMesh);
            disposables.push(haloGeo, haloMat);
        }

        const nameTex = makeNameplateTexture(bot.name, bot.op_label, bot.is_coordinator, isDark);
        const nameMat = new THREE.SpriteMaterial({ map: nameTex, transparent: true, depthWrite: false });
        const nameSprite = new THREE.Sprite(nameMat);
        nameSprite.position.set(0, 1.88, 0);
        nameSprite.scale.set(2.2, 0.56, 1);
        group.add(nameSprite);

        disposables.push(bodyGeo, bodyMat, headGeo, headMat, visorGeo, visorMat, ringGeo, ringMat, nameMat);

        group.position.copy(office.seatPos);
        scene.add(group);

        const actor: BotActor = {
            id: bot.id,
            data: bot,
            officeIndex,
            group,
            bodyMesh,
            headMesh,
            ringMesh,
            haloMesh,
            nameSprite,
            nameMat,
            pos: office.seatPos.clone(),
            target: office.seatPos.clone(),
            lookAt: office.lookAt.clone(),
            activity: 'desk',
            decisionTimer: 1.5 + idx * 1.4,
            spotId: null,
            phaseOffset: idx * 1.1,
            chatTarget: null,
            chatLookAt: null,
            chatUntil: 0,
        };

        if (bot.op_state === 'sleeping') {
            pickIdleDecision(actor);
            actor.pos.copy(actor.target);
            actor.group.position.copy(actor.pos);
        }

        return actor;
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
            'pointer-events-none absolute -translate-x-1/2 -translate-y-full rounded-xl border border-gray-200 bg-white/95 px-3 py-1.5 text-xs shadow-lg backdrop-blur dark:border-white/15 dark:bg-gray-900/95 max-w-[230px] transition-opacity duration-300';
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
                releaseSpot(actor);
                scene.remove(actor.group);
                actors.delete(id);
            }
        }

        let specialistCounter = 0;
        state.bots.forEach((bot) => {
            const slotSeed = bot.is_coordinator
                ? 2
                : specialistCounter === 2
                  ? (++specialistCounter, specialistCounter++)
                  : specialistCounter++;
            const existing = actors.get(bot.id);
            const color = STATE_COLORS[bot.op_state] ?? 0x3b82f6;

            if (!existing) {
                actors.set(bot.id, createActor(bot, slotSeed));
                return;
            }

            const prevState = existing.data.op_state;
            existing.data = bot;
            (existing.bodyMesh.material as THREE.MeshStandardMaterial).color.setHex(color);
            (existing.ringMesh.material as THREE.MeshBasicMaterial).color.setHex(color);

            const office = officeSlots[existing.officeIndex % officeSlots.length];
            office.monitorMat.emissive.setHex(color);

            if (bot.op_state !== 'sleeping') {
                releaseSpot(existing);
                existing.activity = 'desk';
                existing.target.copy(office.seatPos);
                existing.lookAt.copy(office.lookAt);
                refreshNameplate(existing);
            } else if (prevState !== 'sleeping') {
                pickIdleDecision(existing);
            }
        });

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
                const posA = new THREE.Vector3(-0.7, 0, 5.0);
                const posB = new THREE.Vector3(1.7, 0, 5.0);
                speakerA.chatTarget = posA;
                speakerA.chatLookAt = posB;
                speakerB.chatTarget = posB;
                speakerB.chatLookAt = posA;
                const until = performance.now() + 11000;
                speakerA.chatUntil = until;
                speakerB.chatUntil = until;
            }

            pair.forEach((msg, i) => {
                spawnBubble(msg, 9500 + i * 2500);
            });
        }
    };

    const setCameraPreset = (preset: CameraPreset): void => {
        if (preset === 'offices') {
            controls.target.set(-3.0, 0.5, -4.5);
            camera.position.set(-3.0, 14.0, 9.0);
        } else if (preset === 'commons') {
            controls.target.set(3.5, 0.5, 2.2);
            camera.position.set(3.5, 11.5, 12.5);
        } else if (preset === 'recreation') {
            controls.target.set(8.2, 0.5, 6.0);
            camera.position.set(8.2, 10.0, 14.5);
        } else {
            controls.target.set(0, 0.5, 0);
            camera.position.set(0, 21, 24);
        }
        controls.update();
    };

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

    let rafId = 0;
    let prevTime = performance.now();
    const projVec = new THREE.Vector3();

    const animate = (now: number): void => {
        rafId = requestAnimationFrame(animate);
        const dt = Math.min((now - prevTime) / 1000, 0.1);
        prevTime = now;
        const elapsed = now / 1000;

        for (const actor of actors.values()) {
            if (actor.chatTarget && now > actor.chatUntil) {
                actor.chatTarget = null;
                actor.chatLookAt = null;
                if (actor.data.op_state === 'sleeping') {
                    pickIdleDecision(actor);
                }
            }

            if (!actor.chatTarget && actor.data.op_state === 'sleeping') {
                actor.decisionTimer -= dt;
                if (actor.decisionTimer <= 0) {
                    actor.decisionTimer = 10 + Math.random() * 8;
                    pickIdleDecision(actor);
                }
            }

            const dest = actor.chatTarget ?? actor.target;
            const diff = dest.clone().sub(actor.pos);
            diff.y = 0;
            const dist = diff.length();

            if (dist > 0.06) {
                const step = Math.min(dist, dt * 2.7);
                diff.normalize();
                actor.pos.addScaledVector(diff, step);
                actor.group.position.x = actor.pos.x;
                actor.group.position.z = actor.pos.z;
                actor.group.rotation.y = Math.atan2(diff.x, diff.z);
                actor.group.position.y = Math.abs(Math.sin(elapsed * 8.5 + actor.phaseOffset)) * 0.07;
            } else {
                const faceTarget = actor.chatLookAt ?? actor.lookAt;
                const lookDiff = faceTarget.clone().sub(actor.pos);
                if (lookDiff.lengthSq() > 0.001) {
                    actor.group.rotation.y = Math.atan2(lookDiff.x, lookDiff.z);
                }

                if (actor.activity === 'nap' && actor.data.op_state === 'sleeping' && !actor.chatTarget) {
                    actor.group.position.y = 0.16 + Math.sin(elapsed * 1.6 + actor.phaseOffset) * 0.015;
                } else if (actor.activity === 'gaming' && actor.data.op_state === 'sleeping' && !actor.chatTarget) {
                    actor.group.position.y = Math.abs(Math.sin(elapsed * 4.5 + actor.phaseOffset)) * 0.04;
                } else if (actor.data.op_state === 'working') {
                    actor.group.position.y = Math.sin(elapsed * 2.4 + actor.phaseOffset) * 0.02;
                } else {
                    actor.group.position.y = 0;
                }
            }

            if (actor.haloMesh) {
                actor.haloMesh.position.y = 1.5 + Math.sin(elapsed * 2 + actor.phaseOffset) * 0.04;
            }
        }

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

            projVec.set(actor.group.position.x, actor.group.position.y + 2.3, actor.group.position.z);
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
