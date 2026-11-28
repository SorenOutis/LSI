/**
 * Which office and outfit each bot gets. Kept separate from the renderer so the
 * mapping can be tested without a WebGL context.
 */

export interface BotIdentity {
    id: number;
    is_coordinator: boolean;
}

export interface OfficeAssignment {
    officeIndex: number;
    colorIndex: number;
}

/** The executive suite in the middle of the top row. */
export const COORDINATOR_OFFICE_INDEX = 2;
export const COORDINATOR_COLOR_INDEX = 2;

/**
 * One coordinator gets the executive suite and the coordinator colour; every
 * other bot fills the remaining offices and colours in roster order, wrapping
 * when there are more bots than offices.
 */
export function planAssignments(
    bots: ReadonlyArray<BotIdentity>,
    officeCount: number,
    paletteSize: number,
): Map<number, OfficeAssignment> {
    const plan = new Map<number, OfficeAssignment>();

    if (officeCount <= 0 || paletteSize <= 0) {
        return plan;
    }

    const specialistOffices: number[] = [];

    for (let index = 0; index < officeCount; index++) {
        if (index !== COORDINATOR_OFFICE_INDEX % officeCount) {
            specialistOffices.push(index);
        }
    }

    let specialistIndex = 0;

    for (const bot of bots) {
        if (bot.is_coordinator) {
            plan.set(bot.id, {
                officeIndex: COORDINATOR_OFFICE_INDEX % officeCount,
                colorIndex: COORDINATOR_COLOR_INDEX % paletteSize,
            });

            continue;
        }

        plan.set(bot.id, {
            officeIndex:
                specialistOffices.length === 0
                    ? 0
                    : specialistOffices[
                          specialistIndex % specialistOffices.length
                      ],
            colorIndex: specialistColor(specialistIndex, paletteSize),
        });

        specialistIndex++;
    }

    return plan;
}

/** Palette slots for specialists, skipping the colour reserved for the coordinator. */
function specialistColor(specialistIndex: number, paletteSize: number): number {
    const usable = Math.max(1, paletteSize - 1);
    const slot = specialistIndex % usable;

    return slot >= COORDINATOR_COLOR_INDEX ? slot + 1 : slot;
}
