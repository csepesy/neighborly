# Neighborly

A plugin for [FPP (Falcon Player)](https://github.com/FalconChristmas/fpp) that lets your neighbors
tap a button on their phone to play a short announcement over your light show, like
"please turn off your headlights" or "please move your car". The song keeps playing at a
lower volume while the announcement plays, then comes back up.

Neighbors open a web page, enter the code you give them, and tap a button. Your FPP
never has to be reachable from the internet: it checks the page for new requests.

You need two free things: a **Cloudflare** account (for the neighbors' page) and
FPP 10 or newer. Setup takes about 10 minutes.

---

## 1. Make your website

[![Deploy to Cloudflare](https://deploy.workers.cloudflare.com/button)](https://deploy.workers.cloudflare.com/?url=https://github.com/csepesy/neighborly/tree/main/website)

1. Press **Deploy to Cloudflare** above. Sign in to Cloudflare, or make a free account.
   Cloudflare will also ask you to connect GitHub or GitLab, because it keeps a copy of the
   website code in your own account. A free GitHub account is fine.
2. When it asks for settings, fill in:
   - **ACCESS_CODE**: the code you'll give your neighbors, for example `snowman42`.
   - **DEVICE_KEY**: make up a long random password. Only your FPP uses it. Keep it handy
     for step 2.
   - **SHOW_NAME**: the title at the top of the page, for example "Smith Family Lights".
3. Press **Deploy**. Cloudflare creates the page and its database for you.
4. When it finishes, copy your page's address. It looks like
   `https://neighborly.yourname.workers.dev`.

## 2. Install the plugin on FPP

1. In FPP, go to **Content Setup > Plugin Manager**.
2. Paste this into the **Find a Plugin** box at the top:
   ```
   https://github.com/csepesy/neighborly
   ```
   Neighborly shows up below the box. (If nothing appears, FPP only accepts pasted
   addresses at a higher interface level: under **Settings**, set **User Interface Level**
   to **Developer**, then try again.)
3. Press **Install**, then restart FPP when it asks.
4. Open **Content Setup > Neighborly**. Paste your website address and your DEVICE_KEY
   and press **Save**.

The plugin comes with three ready-made announcements (headlights, move your car, car
radio). Press **Test** next to one to hear it.

## 3. Turn it on with your show

Flip the switch at the top of the plugin page to turn Neighborly on.

To have it turn on and off with your show, open your show playlist and add a
**Command** entry at the start of the **Lead In**: command **Neighborly**, State **On**.
Add another at the end of the **Lead Out** with State **Off**. While it's off, FPP doesn't
contact the website at all, and neighbors see that the show is off.

## 4. Give neighbors the link and code

Send them your page's address and the code. They enter the code once and their phone
remembers it. On an iPhone they can tap Share, then **Add to Home Screen**, to get an icon.

---

## Your own buttons and recordings

On the plugin page under **Buttons for neighbors** you can change each button's text and
emoji, pick any recording from FPP's Music folder, add buttons (up to 12) or remove them.
Record your own announcements loud and clear, upload them in **Content Setup > File
Manager > Audio**, pick them, then **Save** and **Test**. The website picks up the new
buttons by itself within a few seconds while Neighborly is on.

## Built-in protection

- Wrong code: 10 tries per phone per 15 minutes, then blocked.
- The same announcement can't repeat for 2 minutes, and any two are at least 20 seconds apart.
- 6 requests per phone per hour.
- The request log (link on the plugin page) shows who pressed what, and when.

## Cost

Free. Neighborly stays well within Cloudflare's free plan: while it's on, FPP's checks
are reads (the free plan allows 5 million a day) and it writes about once a minute.

## Updating

FPP's Plugin Manager shows when an update is available. To update the website, open it
in your Cloudflare dashboard: it rebuilds whenever its copy of the code in your GitHub
account changes.
