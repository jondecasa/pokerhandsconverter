---
title: "CoinPoker Tournament Hand Histories in PokerTracker 4"
slug: coinpoker-tournament-hand-history-pokertracker
excerpt: "Tournament exports from CoinPoker behave differently from cash games. What imports as it is, what breaks, and what the file doesn't contain."
meta_title: "Import CoinPoker Tournament Hands into PokerTracker 4"
meta_description: "How to import CoinPoker tournament hand histories into PokerTracker 4: the download, the big-blinds error, the Hero name and missing summary files."
published: true
---

## Tournaments are a separate download

CoinPoker exports cash games and tournaments separately. In PokerIntel, open **Game History**, choose **Tournaments**, then **Download Hands**. The full steps are in [how to export your hand history from CoinPoker](/blog/how-to-export-hand-history-coinpoker).

## The current format is mostly readable as it is

Unlike cash hands, CoinPoker's current tournament export is laid out in a way PokerTracker 4 reads natively. Rewriting it into another room's style would only break it, so [our converter](/blog/coinpoker-hand-converter) keeps tournament hands in CoinPoker's own format.

There is one exception that causes real trouble.

## The "not able to fetch info" error at high blinds

Once blinds reach 1,000, the hand header writes them with thousands separators, like `(35,000/70,000/10,500)`. PokerTracker's importer can't read that and reports that it **was not able to fetch info from the hand info line**. The hands affected are the late-level ones, which are often the ones you most want to review.

The converter removes those separators from the header and leaves the rest of the hand untouched. If you prefer to do it by hand, edit only the numbers inside the brackets on the first line of each hand.

## Your name stays "Hero"

For cash games you can have your CoinPoker ID written in place of "Hero". In the native tournament format the converter deliberately keeps "Hero": PokerTracker identifies you by it, and renaming it makes the importer treat you as one more anonymous player. In PokerTracker, look for your tournament stats under **Hero**.

## What the file doesn't contain

CoinPoker doesn't create separate tournament summary files, so the download has hand histories only. Your hand stats will be there, but don't expect the tracker to know every finishing position and prize. Check those against your CoinPoker account before trusting an [ROI figure](/blog/poker-tournament-roi-explained).

## Import steps

1. Extract the downloaded file if it is compressed.
2. Upload the `.txt` to the [converter](/blog/coinpoker-hand-converter) and download the result.
3. In PokerTracker 4, use the manual import for hand history files.
4. Check the import log for skipped hands.

The menu route is described in [how to import CoinPoker hands into PokerTracker 4](/blog/import-coinpoker-hands-pokertracker-4). Keep your tracker closed while you play: [CoinPoker doesn't allow third-party HUDs](/blog/is-a-hud-allowed-on-coinpoker).

Once your hands are in, [ICM](/blog/icm-poker-explained-for-beginners) is the first thing worth studying for tournament decisions near the money.
