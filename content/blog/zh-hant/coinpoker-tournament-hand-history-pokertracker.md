---
title: "把 CoinPoker 錦標賽牌譜匯入 PokerTracker 4"
slug: coinpoker-tournament-hand-history-pokertracker
locale: zh-Hant
translation_of: coinpoker-tournament-hand-history-pokertracker
excerpt: "CoinPoker 的錦標賽匯出檔和現金桌不一樣。哪些可以直接匯入、哪裡會出錯，以及檔案裡沒有什麼。"
meta_title: "CoinPoker 錦標賽牌譜匯入 PokerTracker 4"
meta_description: "如何把 CoinPoker 錦標賽牌譜匯入 PokerTracker 4：下載方式、大盲注時的匯入錯誤、Hero 名稱，以及缺少的賽事摘要檔。"
published: true
---

## 錦標賽要另外下載

CoinPoker 的現金桌與錦標賽牌譜是分開匯出的。在 PokerIntel 開啟 **Game History**，選擇 **Tournaments**，再按 **Download Hands**。完整步驟見[如何匯出 CoinPoker 的牌譜](/zh-hant/blog/how-to-export-hand-history-coinpoker)。

## 目前的格式大致可以直接讀取

和現金桌手牌不同，CoinPoker 目前的錦標賽匯出格式，PokerTracker 4 可以原生讀取。改寫成其他撲克室的樣式反而會弄壞它，所以[我們的轉換器](/zh-hant/blog/coinpoker-hand-converter)會保留 CoinPoker 原本的錦標賽格式。

但有一個例外會造成實際問題。

## 大盲注時的「無法讀取資訊」錯誤

當盲注達到 1,000 以上時，手牌標題會加上千分位符號，例如 `(35,000/70,000/10,500)`。PokerTracker 的匯入器讀不懂，會回報 **Was not able to fetch info from hand info line**。受影響的是後期級別的手牌，往往正是你最想檢討的部分。

轉換器只會移除標題裡的千分位符號，手牌其餘內容維持原樣。如果想手動處理，只需修改每手牌第一行括號內的數字。

## 你的名稱維持「Hero」

現金桌可以把「Hero」換成你的 CoinPoker ID。但在原生錦標賽格式中，轉換器刻意保留「Hero」：PokerTracker 靠它辨認你，改名會讓匯入器把你當成另一位匿名玩家。在 PokerTracker 裡請到 **Hero** 底下查看你的錦標賽數據。

## 檔案裡沒有什麼

CoinPoker 不會另外產生錦標賽摘要檔，所以下載內容只有牌譜。手牌數據會有，但別期待追蹤軟體知道每一場的名次與獎金。在相信 [ROI 數字](/zh-hant/blog/poker-tournament-roi-explained)之前，請先和你的 CoinPoker 帳號核對。

## 匯入步驟

1. 如果下載的是壓縮檔，先解壓縮。
2. 把 `.txt` 上傳到[轉換器](/zh-hant/blog/coinpoker-hand-converter)，下載結果。
3. 在 PokerTracker 4 使用手動匯入牌譜檔案。
4. 查看匯入紀錄是否有被略過的手牌。

選單路徑見[把 CoinPoker 牌譜匯入 PokerTracker 4](/zh-hant/blog/import-coinpoker-hands-pokertracker-4)。打牌時請關閉追蹤軟體：[CoinPoker 不允許第三方 HUD](/zh-hant/blog/is-a-hud-allowed-on-coinpoker)。

手牌匯入後，接近錢圈的決策最值得先研究的是 [ICM](/zh-hant/blog/icm-poker-explained-for-beginners)。
