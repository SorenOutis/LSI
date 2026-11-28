import { describe, expect, it } from 'vitest';
import {
    COORDINATOR_COLOR_INDEX,
    COORDINATOR_OFFICE_INDEX,
    planAssignments,
} from '@/filament/office-assignments';

const bots = (count: number, coordinatorAt = 0) =>
    Array.from({ length: count }, (_, index) => ({
        id: index + 1,
        is_coordinator: index === coordinatorAt,
    }));

describe('office assignments', () => {
    it('gives the coordinator the executive suite and its own colour', () => {
        const plan = planAssignments(bots(9, 4), 10, 10);

        expect(plan.get(5)).toEqual({
            officeIndex: COORDINATOR_OFFICE_INDEX,
            colorIndex: COORDINATOR_COLOR_INDEX,
        });
    });

    it('never puts a specialist in the coordinator suite', () => {
        const plan = planAssignments(bots(9, 0), 10, 10);

        for (const [id, assignment] of plan) {
            if (id === 1) continue;

            expect(assignment.officeIndex).not.toBe(COORDINATOR_OFFICE_INDEX);
        }
    });

    it('assigns every office once before wrapping', () => {
        const plan = planAssignments(bots(9, 0), 10, 10);
        const offices = [...plan.values()].filter(
            (a) => a.officeIndex !== COORDINATOR_OFFICE_INDEX,
        );

        expect(new Set(offices.map((a) => a.officeIndex)).size).toBe(
            offices.length,
        );
    });

    it('skips the coordinator colour for specialists', () => {
        const plan = planAssignments(bots(4, 0), 10, 10);
        const colors = [...plan.entries()]
            .filter(([id]) => id !== 1)
            .map(([, a]) => a.colorIndex);

        expect(colors).toEqual([0, 1, 3]);
    });

    it('wraps safely when there are far more bots than offices', () => {
        const plan = planAssignments(bots(40, 0), 10, 10);

        expect(plan.size).toBe(40);

        for (const assignment of plan.values()) {
            expect(assignment.officeIndex).toBeGreaterThanOrEqual(0);
            expect(assignment.officeIndex).toBeLessThan(10);
            expect(assignment.colorIndex).toBeGreaterThanOrEqual(0);
            expect(assignment.colorIndex).toBeLessThan(10);
        }
    });

    it('handles an empty roster and a single office', () => {
        expect(planAssignments([], 10, 10).size).toBe(0);

        const single = planAssignments(bots(2, 0), 1, 10);

        expect([...single.values()].every((a) => a.officeIndex === 0)).toBe(
            true,
        );
    });
});
