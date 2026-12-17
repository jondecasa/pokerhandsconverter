---
title: "CoinPoker 牌譜轉換器：把牌譜匯入 PokerTracker 4、HM3 與 Hand2Note"
slug: coinpoker-hand-converter
locale: zh-Hant
translation_of: coinpoker-hand-converter
excerpt: "CoinPoker 牌譜轉換器在做什麼、追蹤軟體為什麼需要它、檔案裡改了哪些地方，以及如何在幾分鐘內完成轉換。"
meta_title: "CoinPoker 牌譜轉換器：支援 PokerTracker 4、HM3、Hand2Note"
meta_description: "把 CoinPoker 牌譜轉換成 PokerTracker 4、Hold'em Manager 3 與 Hand2Note 讀得懂的格式。支援現金桌與錦標賽、bomb pot、splash pot 與時區設定。"
published: true
---

## 什麼是 CoinPoker 牌譜轉換器？

CoinPoker 牌譜轉換器會把你從 CoinPoker 下載的牌譜檔案，改寫成撲克追蹤軟體讀得懂的排版。手牌、牌面、下注與結果都不變，改變的只是記錄的寫法。

[PokerHandsConverter](/zh-hant) 就是一個在瀏覽器裡使用的 CoinPoker 牌譜轉換器：上傳 `.txt` 檔，下載轉換好的檔案即可，不需要安裝任何東西。

## 為什麼 CoinPoker 牌譜需要轉換

CoinPoker 匯出的格式接近追蹤軟體所預期的 PokerStars 風格，但並不相同。這些差異足以讓匯入失敗，或讓數據出錯：

- 每手牌的**標頭**以 `CoinPoker Hand #` 開頭，遊戲名稱的寫法也不同。
- **貨幣**用 ₮ 符號，而不是美元符號。
- **總結行**在抽水旁邊可能多了 Splash Fee，會造成 [「Invalid Pot Size」錯誤](/zh-hant/blog/fix-invalid-pot-size-error-coinpoker-import)。
- **時間戳記**是歐洲當地時間，沒有美東時間。詳見 [CoinPoker 牌譜的時區](/zh-hant/blog/coinpoker-hand-history-timezone)。
- **特殊手牌**，例如 [bomb pot 與 splash pot](/zh-hant/blog/coinpoker-bomb-pots-splash-pots-hand-history)，有其他撲克室沒有的內容。

## 轉換器做了什麼

- **現金桌與錦標賽。** 每手牌分別判斷，你不需要說明檔案內容。現金桌手牌保留金額，錦標賽手牌保留籌碼數。
- **對得上的抽水。** Splash Fee 會併入抽水數字，讓底池金額吻合。
- **自選時區。** 當地時間加美東時間、只用美東時間，或保留 CoinPoker 原本的時間。
- **Bomb pot 與 splash pot。** 每次上傳都可以選擇保留或排除。
- **使用你自己的名稱。** 在個人資料填入 CoinPoker ID，轉換器就會用它取代「Hero」。
- **提出警告，而不是猜測。** 如果某手牌看起來異常，會告訴你是哪一手。

## 如何轉換你的 CoinPoker 牌譜

1. 從 PokerIntel **匯出牌譜**。CoinPoker 會把下載連結寄給你，完整步驟請看 [如何匯出 CoinPoker 的牌譜](/zh-hant/blog/how-to-export-hand-history-coinpoker)。
2. 如果收到壓縮檔，請先**解壓縮**。
3. 把 `.txt` **上傳**到轉換器，按下轉換。
4. **下載**轉換好的檔案。
5. **匯入**你的追蹤軟體。

單一檔案上限為 50 MB。如果檔案更大，請向 CoinPoker 申請較短的日期範圍。

## 哪些追蹤軟體可以讀取

輸出格式是為 PokerTracker 4 製作的，Hold'em Manager 3 與類似的追蹤軟體也能匯入。各軟體的匯入步驟如下：

- [把 CoinPoker 牌譜匯入 PokerTracker 4](/zh-hant/blog/import-coinpoker-hands-pokertracker-4)
- [把 CoinPoker 牌譜匯入 Hold'em Manager 3](/zh-hant/blog/import-coinpoker-hands-holdem-manager-3)
- [把 CoinPoker 牌譜匯入 Hand2Note](/zh-hant/blog/import-coinpoker-hands-hand2note)
- [在 PokerTracker 4 匯入錦標賽牌譜](/zh-hant/blog/coinpoker-tournament-hand-history-pokertracker)

## 轉換器做不到的事

CoinPoker 不會在你打牌時把牌譜寫進電腦，所以任何轉換器都無法提供即時 HUD，而且 [CoinPoker 本來就不允許第三方 HUD](/zh-hant/blog/is-a-hud-allowed-on-coinpoker)。流程是打完牌、關閉用戶端，再匯出、轉換、匯入、檢討。轉換器也無法找回 CoinPoker 匯出檔裡缺少的手牌。

## 常見問題

### 有免費的 CoinPoker 牌譜轉換器嗎？

PokerHandsConverter 提供免費試用，付費前可以先確認自己的檔案能順利匯入。[方案價格](/zh-hant/pricing) 依你打的級別而定。

### 支援錦標賽嗎？

支援。CoinPoker 的現金桌與錦標賽牌譜是分開匯出的，請兩種都申請，再分別轉換。

### 需要安裝軟體嗎？

不需要。轉換器就在網站上，Windows 與 Mac 都能使用。

### 方案的級別上限怎麼計算？

上限只適用於現金桌：以檔案中最大的大盲和你的方案比較，錦標賽不受限制。如果檔案超出你的方案，可以在同一個畫面直接升級。
