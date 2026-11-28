/**
 * Navigation grid for the 3D office floor: obstacle layout plus A* with
 * line-of-sight smoothing. Deliberately free of three.js so it can be tested.
 */

export interface NavPoint {
    x: number;
    z: number;
}

export const NAV_CELL = 0.5;
export const NAV_MIN_X = -13.5;
export const NAV_MAX_X = 13.5;
export const NAV_MIN_Z = -10.5;
export const NAV_MAX_Z = 10.5;
export const NAV_COLS = Math.round((NAV_MAX_X - NAV_MIN_X) / NAV_CELL) + 1;
export const NAV_ROWS = Math.round((NAV_MAX_Z - NAV_MIN_Z) / NAV_CELL) + 1;
export const NAV_OBSTACLE_MARGIN = 0.35;

/** Potted plants that stand in the open floor. */
export const PLANT_POSITIONS: ReadonlyArray<readonly [number, number]> = [
    [-12.6, -9.8],
    [12.6, -9.8],
    [-3.6, 8.6],
    [12.6, 1.5],
    [-12.6, 8.6],
];

export type NavGrid = Uint8Array;

export function createNavGrid(): NavGrid {
    return new Uint8Array(NAV_COLS * NAV_ROWS);
}

export function blockRect(
    grid: NavGrid,
    minX: number,
    maxX: number,
    minZ: number,
    maxZ: number,
): void {
    const c0 = Math.max(0, Math.floor((minX - NAV_MIN_X) / NAV_CELL));
    const c1 = Math.min(NAV_COLS - 1, Math.ceil((maxX - NAV_MIN_X) / NAV_CELL));
    const r0 = Math.max(0, Math.floor((minZ - NAV_MIN_Z) / NAV_CELL));
    const r1 = Math.min(NAV_ROWS - 1, Math.ceil((maxZ - NAV_MIN_Z) / NAV_CELL));

    for (let r = r0; r <= r1; r++) {
        for (let c = c0; c <= c1; c++) {
            grid[r * NAV_COLS + c] = 1;
        }
    }
}

export function blockCircle(
    grid: NavGrid,
    cx: number,
    cz: number,
    radius: number,
): void {
    const c0 = Math.max(0, Math.floor((cx - radius - NAV_MIN_X) / NAV_CELL));
    const c1 = Math.min(
        NAV_COLS - 1,
        Math.ceil((cx + radius - NAV_MIN_X) / NAV_CELL),
    );
    const r0 = Math.max(0, Math.floor((cz - radius - NAV_MIN_Z) / NAV_CELL));
    const r1 = Math.min(
        NAV_ROWS - 1,
        Math.ceil((cz + radius - NAV_MIN_Z) / NAV_CELL),
    );
    const rSq = radius * radius;

    for (let r = r0; r <= r1; r++) {
        const wz = NAV_MIN_Z + r * NAV_CELL;

        for (let c = c0; c <= c1; c++) {
            const wx = NAV_MIN_X + c * NAV_CELL;

            if ((wx - cx) * (wx - cx) + (wz - cz) * (wz - cz) <= rSq) {
                grid[r * NAV_COLS + c] = 1;
            }
        }
    }
}

/**
 * Walls, desks and fixed furniture. Each office is a 4x3.4 room whose front
 * side stays open so the doorway is walkable.
 */
export function buildOfficeNavGrid(
    officeCoords: ReadonlyArray<readonly [number, number]>,
): NavGrid {
    const grid = createNavGrid();
    const margin = NAV_OBSTACLE_MARGIN;

    for (const [ox, oz] of officeCoords) {
        blockRect(
            grid,
            ox - 2.0 - margin,
            ox + 2.0 + margin,
            oz - 1.8 - margin,
            oz - 1.7 + margin,
        );
        blockRect(
            grid,
            ox - 2.0 - margin,
            ox - 2.0 + margin,
            oz - 1.7,
            oz + 1.6,
        );
        blockRect(
            grid,
            ox + 2.0 - margin,
            ox + 2.0 + margin,
            oz - 1.7,
            oz + 1.6,
        );
        blockRect(
            grid,
            ox - 0.95 - margin,
            ox + 0.95 + margin,
            oz - 1.22 - margin,
            oz - 0.34 + margin,
        );
    }

    // Coffee bar counter and its back wall.
    blockRect(grid, 5.2 - margin, 9.8 + margin, -3.15 - margin, -2.05 + margin);
    // Collaboration hub round table and whiteboard.
    blockCircle(grid, 0.5, 5.0, 1.5 + margin);
    blockRect(grid, -0.9 - margin, 1.9 + margin, 2.6 - margin, 2.9 + margin);
    // Gaming credenza and arcade cabinet.
    blockRect(grid, 6.5 - margin, 9.9 + margin, 1.7 - margin, 2.5 + margin);
    blockRect(grid, 10.6 - margin, 11.6 + margin, 1.9 - margin, 2.7 + margin);

    for (const [px, pz] of PLANT_POSITIONS) {
        blockCircle(grid, px, pz, 0.55);
    }

    return grid;
}

export function worldToGrid(x: number, z: number): [number, number] {
    return [
        Math.max(
            0,
            Math.min(NAV_COLS - 1, Math.round((x - NAV_MIN_X) / NAV_CELL)),
        ),
        Math.max(
            0,
            Math.min(NAV_ROWS - 1, Math.round((z - NAV_MIN_Z) / NAV_CELL)),
        ),
    ];
}

export function gridToWorld(c: number, r: number): NavPoint {
    return { x: NAV_MIN_X + c * NAV_CELL, z: NAV_MIN_Z + r * NAV_CELL };
}

export function isWalkable(grid: NavGrid, x: number, z: number): boolean {
    const [c, r] = worldToGrid(x, z);

    return grid[r * NAV_COLS + c] === 0;
}

export function nearestWalkable(
    grid: NavGrid,
    c: number,
    r: number,
): [number, number] {
    if (grid[r * NAV_COLS + c] === 0) {
        return [c, r];
    }

    for (let rad = 1; rad <= 6; rad++) {
        for (let dr = -rad; dr <= rad; dr++) {
            for (let dc = -rad; dc <= rad; dc++) {
                const nc = c + dc;
                const nr = r + dr;

                if (
                    nc >= 0 &&
                    nc < NAV_COLS &&
                    nr >= 0 &&
                    nr < NAV_ROWS &&
                    grid[nr * NAV_COLS + nc] === 0
                ) {
                    return [nc, nr];
                }
            }
        }
    }

    return [c, r];
}

/**
 * True when every grid cell the segment touches is free. Walks the cells the
 * line crosses instead of sampling: sampling can step over a clipped corner.
 */
export function hasLineOfSight(
    grid: NavGrid,
    a: NavPoint,
    b: NavPoint,
): boolean {
    const ax = (a.x - NAV_MIN_X) / NAV_CELL;
    const az = (a.z - NAV_MIN_Z) / NAV_CELL;
    const bx = (b.x - NAV_MIN_X) / NAV_CELL;
    const bz = (b.z - NAV_MIN_Z) / NAV_CELL;

    let c = Math.round(ax);
    let r = Math.round(az);
    const goalC = Math.round(bx);
    const goalR = Math.round(bz);

    if (cellBlocked(grid, c, r)) {
        return false;
    }

    if (c === goalC && r === goalR) {
        return true;
    }

    const dx = bx - ax;
    const dz = bz - az;
    const stepC = Math.sign(goalC - c);
    const stepR = Math.sign(goalR - r);
    const tDeltaC = dx === 0 ? Infinity : Math.abs(1 / dx);
    const tDeltaR = dz === 0 ? Infinity : Math.abs(1 / dz);
    let tMaxC =
        dx === 0
            ? Infinity
            : (stepC > 0 ? c + 0.5 - ax : ax - (c - 0.5)) / Math.abs(dx);
    let tMaxR =
        dz === 0
            ? Infinity
            : (stepR > 0 ? r + 0.5 - az : az - (r - 0.5)) / Math.abs(dz);

    for (let guard = 0; guard < NAV_COLS + NAV_ROWS + 4; guard++) {
        if (tMaxC <= tMaxR) {
            c += stepC;
            tMaxC += tDeltaC;
        } else {
            r += stepR;
            tMaxR += tDeltaR;
        }

        if (c < 0 || c >= NAV_COLS || r < 0 || r >= NAV_ROWS) {
            return false;
        }

        if (cellBlocked(grid, c, r)) {
            return false;
        }

        if (c === goalC && r === goalR) {
            return true;
        }
    }

    return false;
}

function cellBlocked(grid: NavGrid, c: number, r: number): boolean {
    if (c < 0 || c >= NAV_COLS || r < 0 || r >= NAV_ROWS) {
        return true;
    }

    return grid[r * NAV_COLS + c] === 1;
}

const NEIGHBOURS: ReadonlyArray<readonly [number, number, number]> = [
    [1, 0, 1],
    [-1, 0, 1],
    [0, 1, 1],
    [0, -1, 1],
    [1, 1, 1.414],
    [1, -1, 1.414],
    [-1, 1, 1.414],
    [-1, -1, 1.414],
];

/**
 * A* to the goal, then line-of-sight smoothing. Returns an empty array when the
 * goal cannot be reached, so callers never send a bot through furniture.
 */
export function findPath(
    grid: NavGrid,
    from: NavPoint,
    to: NavPoint,
): NavPoint[] {
    const goalWalkable = isWalkable(grid, to.x, to.z);

    if (hasLineOfSight(grid, from, to)) {
        return [to];
    }

    const [sc0, sr0] = worldToGrid(from.x, from.z);
    const [gc0, gr0] = worldToGrid(to.x, to.z);
    const [sc, sr] = nearestWalkable(grid, sc0, sr0);
    const [gc, gr] = nearestWalkable(grid, gc0, gr0);

    const total = NAV_COLS * NAV_ROWS;
    const gScore = new Float32Array(total).fill(Infinity);
    const fScore = new Float32Array(total).fill(Infinity);
    const cameFrom = new Int32Array(total).fill(-1);
    const closed = new Uint8Array(total);

    const startIdx = sr * NAV_COLS + sc;
    const goalIdx = gr * NAV_COLS + gc;
    gScore[startIdx] = 0;
    fScore[startIdx] = Math.hypot(gc - sc, gr - sr);
    const open: number[] = [startIdx];

    let found = false;

    while (open.length > 0) {
        let bestPos = 0;

        for (let i = 1; i < open.length; i++) {
            if (fScore[open[i]] < fScore[open[bestPos]]) {
                bestPos = i;
            }
        }

        const curr = open.splice(bestPos, 1)[0];

        if (curr === goalIdx) {
            found = true;
            break;
        }

        if (closed[curr]) {
            continue;
        }

        closed[curr] = 1;

        const cc = curr % NAV_COLS;
        const cr = Math.floor(curr / NAV_COLS);

        for (const [dc, dr, cost] of NEIGHBOURS) {
            const nc = cc + dc;
            const nr = cr + dr;

            if (nc < 0 || nc >= NAV_COLS || nr < 0 || nr >= NAV_ROWS) {
                continue;
            }

            const nIdx = nr * NAV_COLS + nc;

            if (closed[nIdx] || grid[nIdx]) {
                continue;
            }

            // No diagonal shortcuts through a corner.
            if (
                dc !== 0 &&
                dr !== 0 &&
                (grid[cr * NAV_COLS + nc] || grid[nr * NAV_COLS + cc])
            ) {
                continue;
            }

            const tentative = gScore[curr] + cost;

            if (tentative < gScore[nIdx]) {
                cameFrom[nIdx] = curr;
                gScore[nIdx] = tentative;
                fScore[nIdx] = tentative + Math.hypot(gc - nc, gr - nr);
                open.push(nIdx);
            }
        }
    }

    if (!found) {
        return [];
    }

    const raw: NavPoint[] = [];
    let cur = goalIdx;

    while (cur !== -1 && cur !== startIdx) {
        raw.push(gridToWorld(cur % NAV_COLS, Math.floor(cur / NAV_COLS)));
        cur = cameFrom[cur];
    }

    raw.reverse();

    // Never aim the final step inside furniture: stop at the nudged cell instead.
    if (raw.length > 0) {
        if (goalWalkable) {
            raw[raw.length - 1] = to;
        }
    } else if (goalWalkable) {
        raw.push(to);
    }

    const smoothed: NavPoint[] = [];
    let anchor = from;
    let idx = 0;

    while (idx < raw.length) {
        let furthest = idx;

        for (let j = raw.length - 1; j > idx; j--) {
            if (hasLineOfSight(grid, anchor, raw[j])) {
                furthest = j;
                break;
            }
        }

        smoothed.push(raw[furthest]);
        anchor = raw[furthest];
        idx = furthest + 1;
    }

    return smoothed;
}
