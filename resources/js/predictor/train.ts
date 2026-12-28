/**
 * Trains the win predictor. Run by `php artisan app:predictor-update`:
 *
 *     node train.ts <games.json> <games directory> <model.json>
 *
 * Node runs this file as it is, so everything it imports by value needs its
 * `.ts` extension and may not use the `@/` alias.
 */
import { existsSync, readFileSync, renameSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { buildRows, calibration, positions, score, train } from './training.ts';
import type { Game, Score } from './training.ts';

/** With fewer games than this, the test at the end is mostly luck. */
const MIN_ROWS = 1000;
const MIN_CENTER_ROWS = 30;

const [indexPath, gamesDirectory, modelPath] = process.argv.slice(2);
const percent = (share: number): string => `${(share * 100).toFixed(1)}%`;
const describe = (label: string, { games, logLoss, accuracy }: Score): string =>
    `  ${label.padEnd(20)} log loss ${logLoss.toFixed(4)}   favourite won ${percent(accuracy)}   (${games} games)`;

const listed = JSON.parse(readFileSync(indexPath, 'utf8')) as Omit<
    Game,
    'teams'
>[];
const games = listed.flatMap((game): Game[] => {
    const path = join(gamesDirectory, `${game.slug}.json`);

    if (!existsSync(path)) {
        return [];
    }

    const { teams } = JSON.parse(readFileSync(path, 'utf8')) as Game;

    return [{ ...game, teams }];
});
const rows = buildRows(games);

console.log(
    `${games.length} of ${listed.length} games downloaded, ${rows.length} usable for training.`,
);

if (rows.length < MIN_ROWS) {
    console.log(
        `At least ${MIN_ROWS} are needed, so the model was left alone.`,
    );
    process.exit(0);
}

const result = train(rows);

console.log(`\nTested on the newest ${result.test.length} games:`);
console.log(describe('This model', result.model));
console.log(describe('Summed MVP', result.summedMvp));
console.log(`  ${'Coin flip'.padEnd(20)} log loss ${Math.log(2).toFixed(4)}`);

console.log('\nWhen it gives the favourite:');

for (const band of calibration(result.test, result.tested)) {
    console.log(
        `  ${percent(band.predicted)} on average, they won ${percent(band.won)}   (${band.games} games)`,
    );
}

console.log('\nBy center:');

for (const center of new Set(result.test.map((row) => row.center))) {
    const atCenter = result.test.filter((row) => row.center === center);

    if (atCenter.length >= MIN_CENTER_ROWS) {
        console.log(describe(center, score(atCenter, result.tested)));
    }
}

console.log('\nWeight per MVP point:');

for (const position of positions) {
    console.log(
        `  ${position.padEnd(20)} ${result.weights[position].toFixed(4)}`,
    );
}

if (!result.passed) {
    console.log(
        '\nNot saved: it did not beat the summed MVP. The model was left alone.',
    );
    process.exit(0);
}

writeFileSync(
    `${modelPath}.tmp`,
    JSON.stringify({
        trained_at: new Date().toISOString(),
        games: rows.length,
        log_loss: result.model.logLoss,
        weights: result.weights,
    }),
);
renameSync(`${modelPath}.tmp`, modelPath);
console.log('\nSaved the new model.');
