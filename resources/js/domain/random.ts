/**
 * A source of random numbers in [0, 1). Domain code takes one instead of
 * calling Math.random, so a test can replay any run from its seed.
 */
export type Rng = () => number;

/**
 * A seeded generator (mulberry32): the same seed always gives the same
 * sequence. Small and fast; it is for picking teams, not for secrets.
 */
export function createRng(seed: number): Rng {
    let state = seed >>> 0;

    return () => {
        state = (state + 0x6d2b79f5) >>> 0;
        let mixed = state;
        mixed = Math.imul(mixed ^ (mixed >>> 15), mixed | 1);
        mixed ^= mixed + Math.imul(mixed ^ (mixed >>> 7), mixed | 61);

        return ((mixed ^ (mixed >>> 14)) >>> 0) / 4294967296;
    };
}

/**
 * A fresh seed, for when the result should differ every time.
 */
export function randomSeed(): number {
    return Math.floor(Math.random() * 4294967296);
}

/**
 * A shuffled copy (Fisher–Yates): every order is equally likely.
 */
export function shuffled<T>(items: readonly T[], rng: Rng): T[] {
    const result = [...items];

    for (let index = result.length - 1; index > 0; index--) {
        const other = Math.floor(rng() * (index + 1));
        [result[index], result[other]] = [result[other], result[index]];
    }

    return result;
}
