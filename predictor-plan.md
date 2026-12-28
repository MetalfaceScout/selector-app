# Win predictor in selector-app

Goal: predict who wins an SM5 game with a logistic model that is trained and run entirely in selector-app. No Python, no extra service.

Status on 2026-12-20: steps 1 to 3 are built and tested on made-up games. Only 2 real games are downloaded, so there is no real result yet. Nothing shows on the board.

## Approach

- Model: `P(team wins) = sigmoid(sum of weight per position × (team rating − other team's rating))`. Five inputs: commander, heavy, scouts, ammo and medic.
- Ratings come from the existing `balanceRating()` in `resources/js/domain/ratings.ts`: average MVP at the position, from the center once there are 5 games there, pulled toward average when there are few games. Guests and unrated positions already work.
- Training is TypeScript run by Node, so it uses the same rating code as the live app.
- The model is saved to `storage/app/private/predictor/model.json`. It is not committed, so the server can retrain itself and a deploy does not overwrite it.

## What we learned from the data

- **lfstats lists the winning team first.** Team order gives the answer away, so each training row is winner minus loser.
- **No side advantage.** Red usually plays green, not blue, so lfstats' sides do not map to ours. The per-center side adjustment is dropped too.
- lfstats lists 9,574 SM5 games from November 2019 to December 2026, about 2,300 of them this year. That is roughly 45 new games a week.
- Each game is saved whole, with penalties, highlights and the MVP breakdown: about 16 KB a game, 150 to 190 MB in total. Trying another stat never needs a new download.
- `steps` was empty in every game checked. `tdf_url` links each game's raw event log, should we ever want it.

## Steps

1. **Download games: built, not run in full.** `php artisan app:lfstats-download-games` fetches only missing games, oldest first, and can be stopped and resumed.
    - It pauses one second between games and sends one request at a time. With the reply time that is about 1.7 seconds a game, so the full download takes about 4.5 hours.
    - Failed requests are retried after 5 seconds, and it stops after 5 failed games in a row.
    - Saved games are not fetched again, so a score lfstats corrects later stays as it was. Games lfstats excludes drop out of training at the next update.
2. **Build training rows: built.** Players are rated only from games before the one being predicted. Draws, uneven teams and anything outside 5v5 to 7v7 are skipped, but still count toward later ratings.
3. **Train and test: built, waiting for real games.** `php artisan app:predictor-update` downloads new games and retrains. Add `--skip-download` to only retrain.
    - It learns from the oldest 70%, tunes on the next 15% and tests on the newest 15%.
    - It reports log loss, calibration and accuracy, overall and by center.
    - A new model replaces the old one only if it beats summed MVP and a coin flip on log loss. **Stop here and review the first real report.**
4. **Predict: function built, not connected.** `winProbability()` is in `resources/js/domain/predictor.ts`. The page still needs the weights, as an Inertia prop from `SelectorController` that is null when there is no model.
5. **Show it.** Put "Red 54%" beside the MVP totals in `team-board.tsx`, only when every seat is filled.
6. **Matchmake with it (separate change).** Add an `even-odds` mode to `MatchmakeMode` in both PHP and TypeScript, with a `bestDeal` goal of close to 50%.

## Running it on the server

The first full download runs on the server, not on a development machine.

1. Before deploying, set a real contact in the server's `.env`. The default is still the placeholder `+your-contact`, and `deploy.sh` caches the config.

    ```
    LFSTATS_USER_AGENT="selector-app/1.0 (+https://your-site-or-email)"
    ```

2. Push, then deploy: `sudo -u selector /var/www/selector/deploy.sh`. It ends with a reminder about `push-games.sh`, which can be ignored when downloading on the server.
3. Check that `sudo -u selector node -v` says 22.18 or newer. Training cannot run on anything older.
4. Start the first run so that it survives logging out:

    ```bash
    sudo -u selector bash -c 'cd /var/www/selector && nohup php artisan app:predictor-update >> storage/logs/predictor.log 2>&1 &'
    ```

5. Follow it with `sudo tail -f /var/www/selector/storage/logs/predictor.log`. It reports every 100 games, and the training report comes at the end. Avoid deploying meanwhile. If it stops, run step 4 again.
6. **After the first run finishes**, add the scheduler to the `selector` user's crontab. Adding it earlier could start a second download alongside the first, because the overlap lock only covers scheduled runs.

    ```
    * * * * * cd /var/www/selector && php artisan schedule:run >> /dev/null 2>&1
    ```

It then updates every Monday at 11:00 UTC and adds each report to `storage/logs/predictor.log`.

`push-games.sh` copies games from a development machine to the server. It is only needed if the full download is ever done there instead, and has not been tried against the real server.

## Stats to try after the first result

Add one at a time and keep it only if it improves the tuning games, not the final test. Always use averages from earlier games.

- **First:** hit diff, uptime, medic lives left, and recent form (such as the last 10 games).
- **Then:** resupplies given, SP earned and spent, assists, games played at the position, and how often teammates have played together.
- Accuracy, medic hits, missiles, nukes, 3-hit shots and boosts are already part of MVP, so they may add less.
- The app stores only MVP, accuracy and games per position. Any other stat must also be saved for each player before the board can use it.

## To settle

- **Permission from lfstats.** The docs give no rate limit for these routes, and `robots.txt` neither allows nor forbids AI training. Asking the owner would settle it, and they may have a bulk export.
- **Guests and typed ratings cannot be tested**, because lfstats has no equivalent. The model answers for them, but we will not know how well.

## The old lf-predictor

It stays untouched. Archive it once step 3 passes. Do not compare against its past results, because two bugs made them look better than they were:

- `data.py` line 277 uses `<=` on the date, so averages include the game being predicted.
- `neural_net_train.py` uses `skip(validate_size)` instead of `skip(train_size)`, so most validation games were also training games.
