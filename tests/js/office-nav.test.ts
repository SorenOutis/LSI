import { describe, expect, it } from 'vitest';
import {
    NAV_CELL,
    NAV_COLS,
    NAV_ROWS,
    buildOfficeNavGrid,
    findPath,
    hasLineOfSight,
    isWalkable,
    nearestWalkable,
    worldToGrid,
} from '@/filament/office-nav';

// The same ten suites the renderer builds.
const OFFICES: Array<[number, number]> = [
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

const grid = buildOfficeNavGrid(OFFICES);

/** Walk a segment and return the first point that lands on an obstacle. */
const blockedOnSegment = (
    from: { x: number; z: number },
    to: { x: number; z: number },
) => {
    const steps = Math.ceil(
        Math.hypot(to.x - from.x, to.z - from.z) / (NAV_CELL * 0.25),
    );

    for (let i = 1; i < steps; i++) {
        const t = i / steps;
        const x = from.x + (to.x - from.x) * t;
        const z = from.z + (to.z - from.z) * t;

        if (!isWalkable(grid, x, z)) {
            return { x, z };
        }
    }

    return null;
};

const assertPathIsWalkable = (path: Array<{ x: number; z: number }>) => {
    expect(path.length).toBeGreaterThan(0);

    for (let i = 0; i < path.length; i++) {
        expect(blockedOnSegment(path[i], path[i + 1] ?? path[i])).toBeNull();

        if (i > 0) {
            expect(blockedOnSegment(path[i - 1], path[i])).toBeNull();
        }
    }
};

describe('office nav grid', () => {
    it('blocks office desks and walls but leaves the room doorway open', () => {
        const [ox, oz] = OFFICES[0];

        expect(isWalkable(grid, ox, oz - 1.05)).toBe(false); // desk
        expect(isWalkable(grid, ox - 2, oz - 0.5)).toBe(false); // left wall
        expect(isWalkable(grid, ox, oz + 0.9)).toBe(true); // seat in front
    });

    it('blocks furniture that stands in the open floor', () => {
        expect(isWalkable(grid, 7.5, -2.6)).toBe(false); // coffee counter
        expect(isWalkable(grid, 0.5, 5.0)).toBe(false); // hub table
        expect(isWalkable(grid, -3.6, 8.6)).toBe(false); // potted plant
        expect(isWalkable(grid, 0, 0)).toBe(true); // open floor
    });

    it('walks in a straight line when nothing is in the way', () => {
        const path = findPath(grid, { x: -2, z: 0 }, { x: 2, z: 0 });

        expect(path).toEqual([{ x: 2, z: 0 }]);
    });

    it('routes around walls instead of through them', () => {
        const from = { x: OFFICES[0][0], z: OFFICES[0][1] + 0.9 };
        const to = { x: 2.5, z: 6.5 };
        const path = findPath(grid, from, to);

        assertPathIsWalkable([from, ...path]);
        expect(path.at(-1)).toEqual(to);
        expect(path.length).toBeGreaterThan(1);
    });

    it('stops at the edge of furniture instead of walking into it', () => {
        const from = { x: OFFICES[0][0], z: OFFICES[0][1] + 0.9 };
        const insideTable = { x: 0.5, z: 5.0 };
        const path = findPath(grid, from, insideTable);
        const last = path.at(-1)!;

        assertPathIsWalkable([from, ...path]);
        expect(last).not.toEqual(insideTable);
        expect(isWalkable(grid, last.x, last.z)).toBe(true);
    });

    it('never reports line of sight through a solid counter', () => {
        expect(
            hasLineOfSight(grid, { x: 7.5, z: -4.2 }, { x: 7.5, z: -1.4 }),
        ).toBe(false);
        expect(hasLineOfSight(grid, { x: -2, z: 0 }, { x: 2, z: 0 })).toBe(
            true,
        );
    });

    it('returns no path when the goal is completely walled in', () => {
        const g = new Uint8Array(NAV_COLS * NAV_ROWS).fill(1);
        const [c, r] = worldToGrid(0, 0);

        for (let dr = -1; dr <= 1; dr++) {
            for (let dc = -1; dc <= 1; dc++) {
                g[(r + dr) * NAV_COLS + (c + dc)] = 0;
            }
        }

        expect(findPath(g, { x: 10, z: 10 }, { x: 0, z: 0 })).toEqual([]);
    });

    it('nudges a blocked start or goal onto the nearest walkable cell', () => {
        const [c, r] = worldToGrid(7.5, -2.6);
        const [nc, nr] = nearestWalkable(grid, c, r);

        expect([nc, nr]).not.toEqual([c, r]);
        expect(grid[nr * NAV_COLS + nc]).toBe(0);
    });

    it('is deterministic for the same start and goal', () => {
        const from = { x: OFFICES[3][0] + 2.5, z: OFFICES[3][1] + 2 };
        const to = { x: 8.2, z: 8.6 };

        expect(findPath(grid, from, to)).toEqual(findPath(grid, from, to));
    });
});
