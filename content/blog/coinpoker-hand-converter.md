---
title: "CoinPoker Hand Converter: Get Your Hands into PokerTracker 4, HM3 and Hand2Note"
slug: coinpoker-hand-converter
excerpt: "What a CoinPoker hand converter does, why trackers need one, what changes in the file, and how to convert your hand history in a few minutes."
meta_title: "CoinPoker Hand Converter for PokerTracker 4, HM3 & Hand2Note"
meta_description: "Convert CoinPoker hand histories for PokerTracker 4, Hold'em Manager 3 and Hand2Note. Cash games and tournaments, bomb pots, splash pots and time zones."
published: true
---

## What is a CoinPoker hand converter?

A CoinPoker hand converter takes the hand history file you download from CoinPoker and rewrites it into the layout poker trackers are built to read. The hands, cards, bets and results stay the same. What changes is how they are written down.

[PokerHandsConverter](/) is a CoinPoker hand converter that runs in your browser: you upload the `.txt` file and download the converted one. There is nothing to install.

## Why CoinPoker hands need converting

CoinPoker's export is close to the PokerStars-style format trackers expect, but not the same. The differences are enough to make an import fail or to produce wrong numbers:

- **The header** of each hand starts with `CoinPoker Hand #` and names the game its own way.
- **The currency** is shown with the ₮ sign instead of a dollar sign.
- **The summary line** can carry a Splash Fee next to the rake, which leads to ["Invalid Pot Size" errors](/blog/fix-invalid-pot-size-error-coinpoker-import).
- **The timestamps** are European local time, with no Eastern Time stamp. See [CoinPoker hand history time zones](/blog/coinpoker-hand-history-timezone).
- **Special hands** such as [bomb pots and splash pots](/blog/coinpoker-bomb-pots-splash-pots-hand-history) have lines other rooms don't use.

## What the converter does

- **Cash games and tournaments.** Each hand is detected on its own, so you don't have to say what the file contains. Cash hands get money amounts; tournament hands keep chip counts.
- **Rake that adds up.** The Splash Fee is folded into the rake figure, so the pot balances.
- **Time zone of your choice.** Local time plus an Eastern Time stamp, Eastern Time only, or CoinPoker's time left as it is.
- **Bomb pots and splash pots.** Keep them or leave them out, per upload.
- **Your own name.** Add your CoinPoker ID in your profile and the converter puts it in place of "Hero".
- **Warnings instead of guesses.** If a hand looks odd, you are told which one.

## How to convert your CoinPoker hand history

1. **Export your hands** from PokerIntel. CoinPoker emails you a download link; the full steps are in [how to export your hand history from CoinPoker](/blog/how-to-export-hand-history-coinpoker).
2. **Extract the file** if it arrives compressed.
3. **Upload the `.txt`** to the converter and press Convert.
4. **Download the converted file.**
5. **Import it into your tracker.**

Files up to 50 MB are accepted. If yours is bigger, request a shorter date range from CoinPoker.

## Which trackers can read the result

The output is made for PokerTracker 4, and Hold'em Manager 3 and similar trackers import it too. The import routes are covered step by step:

- [Import CoinPoker hands into PokerTracker 4](/blog/import-coinpoker-hands-pokertracker-4)
- [Import CoinPoker hands into Hold'em Manager 3](/blog/import-coinpoker-hands-holdem-manager-3)
- [Import CoinPoker hands into Hand2Note](/blog/import-coinpoker-hands-hand2note)
- [Tournament hand histories in PokerTracker 4](/blog/coinpoker-tournament-hand-history-pokertracker)

## What a converter can't do

CoinPoker doesn't write hand histories to your computer while you play, so no converter can give you a live HUD, and [CoinPoker doesn't allow third-party HUDs](/blog/is-a-hud-allowed-on-coinpoker) anyway. You play your session, close the client, then export, convert, import and review. A converter also can't recover hands that are missing from CoinPoker's export.

## Frequently asked questions

### Is there a free CoinPoker hand converter?

PokerHandsConverter has a free trial, so you can check that your own files import cleanly before paying. The [plans](/pricing) are priced by the stakes you play.

### Does it work with tournaments?

Yes. CoinPoker exports cash games and tournaments separately, so request both and convert each file.

### Do I need to install anything?

No. The converter runs on the website, so it works from Windows or Mac.

### Which hands count for my plan's stake limit?

The limit applies to cash games: the biggest blind in the file is compared with your plan. Tournaments are not limited. If a file is above your plan, you can upgrade from the same screen.
