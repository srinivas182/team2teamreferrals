# Changelog

All notable changes are recorded here. Versions follow Semantic Versioning once the application exists (from Sprint 3).

## [Unreleased]

### Referral fee agreed per referral, inside the network's range
1. **Network range:** a group sets only a minimum and maximum referral fee (default 5%–50%) and a default. HQ sets the same on the group's Pricing tab.
2. **Sender asks for a %:** the send form has the fee, prefilled with the network default, limited to the range. The agreement the sender signs states it.
3. **Before accepting, the teams can agree a different %:** either side proposes a % (with a note), and the other accepts, counters or keeps the current fee. The other team is emailed and told in the app. When a new % is agreed the agreement is rewritten, and the sender's signature carries over. Fee history shows every step.
4. **Confirm and accept:** accepting opens a confirmation showing the agreed % highlighted, with an example amount, the agreement, consent and typed name. Confirm signs the agreement, accepts the referral and assigns the client.
5. **Accepted:** the receiver sees "the client is now yours", the agreed fee, the agreement status and next steps.
6. The fee can’t change once the receiving team has signed.
7. Security: cbor-php 3.5.2, ws 8.23.4.

### Fixes from testing, and a better group-owner menu
1. **Fixed: sending a message, accepting the referral agreement and moving a pipeline stage failed ("something went wrong").** Live updates were sent during the request and the realtime hub refused them (its tokens named the internal address, not the public one). The tokens now name the public hub address, and live updates go out from the queue, so they can never block what a user is doing.
2. **Fixed: marking a referral Won** didn't send the earnings you typed, so it kept asking for them.
3. **Inbox badge** now counts new referrals waiting for you to accept.
4. **Referral agreement** opens as a clean, full-width document instead of a box inside a box.
5. **Pipeline** columns wrap onto rows; no sideways scrolling.
6. **Error page:** "Back to home" goes to your portal home when you're signed in, not the public page.
7. **My group** (network owners and assistants) is a highlighted, collapsible section near the top of the menu. **Invite pros to cities** comes first: every city of the network, open ones first, filter by state, invite from the row, just like HQ. The seat map keeps the map and CSV upload.
8. Server task **app-errors** (read-only): checks the cache, database and realtime hub, for diagnosing problems.

### Cities board counts follow the filters
1. The Open / Invited / Applied / Claimed / All counts on the Cities board now count only the cities in the chosen state (and search), so a tab never shows a number the list then hides. An empty list says which filter is on and offers "Clear filters".

### Deploys make room before pulling
1. A deploy failed because the server's disk was full while pulling the new image (it rolled back by itself). Every deploy now clears room automatically before pulling: older Team to Team images (keeping the live release and the one before it), dangling layers, Docker build cache older than three days, and all build cache when under 5 GB is free. It logs the free space. Running containers, backups and other apps' images are never touched.
3. **No lockout while waiting for the broker:** a team whose broker hasn't approved yet can use everything (team page, invitations, sending referrals). A reminder shows at the top with a link to Brokerage. Until the broker approves, new referrals for the team's city still go to its backup.
2. New server tasks: **disk-report** (free space, Docker usage, biggest folders) and **disk-cleanup** (older Team to Team images, dangling layers, Docker build cache, deploy logs older than 30 days). Backups, running containers and other apps' images are never touched.

### People who run a network, and team assistants inviting members
1. **Co-owners and network assistants:** on the Group overview, an owner (or HQ, on the admin Owners tab) invites someone by first name, last name, email and role. They get a branded email, sign up or sign in with that email, and accept.
   - **Co-owner:** everything the owner can do.
   - **Network assistant:** the Cities board, invitations to open cities (sent in their own name) and deciding applications; no pricing, rules, referrals, settings or people.
   - Owners and HQ can cancel invitations and remove people; a network always keeps at least one owner.
2. **Team assistants invite members:** a team's assistant can now invite members (and cancel those invitations). Only the leader adds assistants or removes people.
4. Security updates: email-validator 4.0.7, CommonMark 2.12.2, HTML5 parser 2.15.1.
3. Fixed: the "My group" menu now shows for network owners everywhere in the app, and for assistants with the pages they work on.

### HQ chooses the sender name
1. On the admin Cities tab, "Send invitations from" sets the name the invitation email uses ("… invited you", and the signature). Left empty, it's "Team to Team Referrals". A network owner's invitations always use the owner's own name.

### HQ gets the city board too
1. The admin network page has a **Cities** tab: the same board the network owner sees (claimed / applied / invited / open, filters), with Invite on each open city (first name, last name, email). HQ no longer has less than a network owner.
3. Security updates: Carbon 3.17.0 and PKI framework 1.7.0.
2. Invitations sent by HQ staff come from "Team to Team Referrals"; an owner's invitations still come in their own name.

### Delray Beach, FL
1. The master list's "Del Ray" is Delray Beach, FL: Residential Agent Alliance now takes Delray Beach, FL instead of Del Rio, TX (still 367 cities).

### HQ login email
1. The HQ (super admin) login moves to the company mailbox on deploy. It only changes when there is exactly one super admin (or, with none, one staff account) and no other account uses the address; the deploy log says whether it changed. Set a new password with "Forgot password".

### Owner city board and personal invitations
1. **Cities board on the owner's Group overview:** every city the network takes, with claimed / applied / invited / open counts and a progress bar; filter by status and state, or find a city.
2. **Invite from an open city:** first name, last name and email, then "Send invitation". The pro gets a personal, branded email from the owner; sign-up starts filled in with their name and email, and accepting claims the city for their team straight away.
3. **Residential real estate wording:** invitations from a residential real estate network speak to agents: buyer and seller referrals, broker-to-broker referral fees, and what to have ready (license, managing broker). Other networks get a general version.
4. Invitations (one by one or from a CSV with first name / last name columns) only go to cities the network takes.
5. Owner menu: "Invite pros and seat map"; the owner dashboard links to inviting by email.

### Residential real estate opens to the Alpha squad cities first
1. Residential Agent Alliance now takes teams only in the 367 cities on the Alpha squad list (from the master list's 369 rows: counties and areas mapped to their main city, Long Island and Northern Virginia covered by cities already on the list). Coral Springs, Miramar, Sandy Springs, Johns Creek, Bloomington (MN) and Summerlin were added to the platform's cities.
2. `php artisan t2t:network:cities <network> <file.csv> [--add]` opens a network to a list of cities (state, city, and lat/lon/population for a city the platform doesn't have yet); `--add` adds to the network's current list. For the Beta, Gamma and Delta lists later.
3. Security updates: Fortify 1.45 (login throttle fix) and CommonMark 2.11.1. The production image pins the PHP Redis extension to 6.2.0 (a newer release no longer builds).
4. Test fix: the earnings test no longer fails when it runs in the last days of December.

### Members have 1 hour to accept by default
1. A team that hasn't chosen a time now gives its members 1 hour to accept a new referral (never more than the network's own response time) before the leader is told. It was a quarter of the network's response time. Teams that picked a time keep it; the default sharing stays "Open to everyone (first to accept)".

### Sign-up links that lead to a network, and the Terms and Privacy pages
1. **/register?network={network}:** for a live, public network, the sign-up page says "Join {network} and claim your city" and, after sign-up, takes the new member straight to that network's claim form (the same as /claim/{network}). Other values are ignored.
2. **Terms and Privacy live:** the default Terms of service and Privacy policy are published at /terms and /privacy where the site had none (a page someone has edited is left alone). Company name, support email, address and governing state come from Admin → System → General.
3. Fixed: the sign-up page linked to /legal/terms and /legal/privacy, which didn't exist. They now link to /terms and /privacy, and the old addresses redirect there permanently.

### Claim links, only open networks at claim (real estate first), and Premium extras
1. **Only live networks can be claimed:** members see and can apply only to networks that are live and public; a draft network's claim page and form now return "not found" even by direct link (staff can still open them to test).
2. **Real estate only at launch:** a one-time update puts every live network outside real estate back to draft and makes the real estate launch networks live (if the real estate industry is live).
3. **Go live / back to draft in bulk:** tick networks on the admin Networks page and press "Go live" or "Back to draft". A network whose industry isn't live is skipped and named.
4. **Filter by category:** the member Networks list has category chips (All, Real estate, …) and says when nothing is open yet.
5. **Claim links:** /claim/{network} takes a visitor to sign up, then straight to that network's claim form (an optional city is kept). Shared from the admin network page, the network owner's dashboard and each team's Invites page, where the link carries the team's invite code so the new pro is credited to them. A draft or private network's link goes to the networks page instead.
6. **Premium ($19/team) now includes:** featured first in the member directory, a "Featured member" badge on the public profile, first place among nearby teams about as close (within 10 miles of each other) in referral matches, and 300 instead of 100 AI credits per seat. The pricing page and the Billing page list these, and pricing pages still showing the old one-line copy are updated.
7. Fixed: re-saving a pricing page from code could fail on plan features stored as a list.

### A default broker-to-broker referral agreement, so no claim or referral is blocked
1. **Standard agreement for everyone:** real estate referrals are signed on Team to Team's standard broker-to-broker referral agreement (version 1) whenever the receiving brokerage has no form of its own. A referral never waits for a form any more; both agents sign and both brokers countersign as before (and can still reject or propose their own terms).
2. **Chosen at claim time:** when a team claims a real estate city it reads the standard agreement (link to the PDF) and either ticks "I agree" or uploads its brokerage's own form. Who accepted, when and which version is recorded. Skipped when the brokerage already has its own form.
3. **Change it any time:** the Brokerage page shows which agreement applies; owners can agree to the standard one there or upload their brokerage's form, which then wins for new referrals (signed referrals keep their version).
4. Public PDF at /referral-agreement.pdf. Referrals that were saved waiting for a form are released and their senders told. Form reminders only go to teams that chose to give their own form. The admin "testing" switch for the standard agreement is retired.
5. Security: Guzzle 8.8.1, Laravel Octane 2.28, Symfony 7.4.27 components and laminas-diactoros 3.10.2 (new advisories).

### Leaderboards: today, this week, this month, this quarter, for your team, your network and all networks
1. **Three boards:** *My team* (each member's referrals, seen only inside the team, everyone listed), *My network* (teams in one network) and *All networks* (teams across the platform).
2. **Periods:** today, this week, this month, this quarter and all time, in each viewer's time zone.
3. **What counts:** accepted referrals sent, so junk referrals don't climb the board; ties go to the most closed. Medals for the top three, ▲▼ moves since last period, "You" highlighted, and how many more referrals move you up.
4. **Where it shows:** a "Leaderboard · this week" card on every member's dashboard (their place in the team; the team's place in its network and across all networks), a "Top teams this week" card on the admin home, and the full Leaderboards page (Network menu). Network owners see their networks; staff see every network.
5. **Opt out:** a team leader can take the team off the all-networks board; network and team boards always show.
6. Restricted (Tier B) industries still rank service quality only, and their referrals never count on the all-networks board. The trust score moves off the board (it stays on profiles, the directory and Performance).
7. Security: laminas/laminas-diactoros updated to 3.10.1 (advisory GHSA-j3w3-jvjp-wgcf).

### The Platform Usage Fee is billed in advance
1. **On the 1st, for the month ahead** (by the day for a part month), instead of for the month just ended. Every network switches; admins can set a network back to "the month just ended" (Admin → network → Pricing).
2. **Credits, not surprises:** days a team was paused for sending too few referrals, or a free quiet month where the network offers it, are credited on the next invoice, after any multi-city discount.
3. **No day billed twice or missed:** a seat remembers the last day it's paid for. The first run after a network switches bills the month just ended and the month ahead together.
4. Premium, API plan and private networks are still billed for the month just ended.
5. **Wording:** the fee rule, claim card, billing page, fee status, help article and Terms say "billed on the 1st for the month ahead". The published Terms also now say the fee starts after the first closed referral (they still said first accepted referral); only an unedited Terms page is changed, as a new version that can be rolled back.

### Routing rules for incoming referrals
1. **By city:** a team with more than one city can send referrals for chosen cities to one member first.
2. **By type:** send referrals with a chosen answer on the referral form (for example buying or selling) to one member first.
3. **Fallback person:** gets a referral nobody accepted on their offer (a routed one, or after everyone has had a turn), before it's shared the usual way.
4. Works with every sharing mode (open to everyone, take turns, leader assigns). The routed person has the members' time to accept; the leader and assistants can always accept or assign. Set on the Team page (leader only).

### Richer team profiles: intro video, Meet the team, social links, Google reviews
1. **Intro video:** paste a YouTube, Vimeo or Loom link on the Team page; it plays at the top of the public profile (YouTube in privacy mode).
2. **Meet the team:** each member gets a profile card (title, short bio, photo, show or hide). The leader or an assistant edits any card; each member can edit their own.
3. **Social links:** LinkedIn, Facebook, Instagram, YouTube, TikTok and X now show on the public profile and in its search data. Fixed: the one-tap settings on the Team page no longer clear the social links.
4. **Google reviews:** link the team's Google Business Profile (find it by name and town, or paste its Place ID). The Google rating, review count and up to five recent reviews show on the profile with Google's attribution and a link to all reviews; refreshed daily. Needs a Google Places API key in Admin → Integrations (stored encrypted); without it the profile still links to the reviews on Google.

### W-9s for referral fees, year-end summaries, a yearly form check, and a test agreement
1. **Who gives the W-9:** in real estate the referring brokerage (fees go brokerage to brokerage: its EIN, or the owner's SSN for a sole proprietor); in other industries the referring team (its EIN, or the owner's SSN).
2. **Easy to give:** **More → Tax form (W-9)** for team owners, and a **W-9** tab in the broker office. Fill in a substitute W-9 here (signed electronically under the IRS certification) or upload a signed PDF. In real estate a team owner can upload the brokerage's W-9 too.
3. **Kept safe:** the TIN and the PDF are encrypted; screens show only the last 4 digits. Only the owner and the teams or brokers who pay it fees can open it, and every opening is logged.
4. **Asked well in advance:** when a referral that carries a fee is accepted, the referring team (and in real estate its broker, by email) is asked to add the W-9. It's asked again when the fee falls due, at most once a week, and never once a W-9 is on file. Earnings shows a reminder until it's there.
5. **Paying side:** Earnings and the broker office show each payee's W-9 (or "No W-9 yet") beside fees to pay.
6. **Year-end summary (from 5 January):** each paying team gets last year's fees by payee, with W-9 status and whether the 1099-NEC threshold was reached ($2,000 for 2026 payments; $600 before); real estate brokers get it by email. Payees get what they were paid. A CSV by payee is on Earnings for the accountant. Team to Team doesn't pay fees or file 1099s.
7. **Yearly referral form check (from 2 January):** real estate team owners and their brokers are asked whether their brokerage's referral agreement is still current, and to upload an updated one if it changed. Referrals already signed keep their version.
8. **Testing switch (admin → network → Rules, real estate):** "Use the standard referral agreement" lets referrals go to a team whose brokerage hasn't uploaded a form, signed on a clearly labelled standard test agreement. A brokerage's own form always wins. Turn it off after testing; referrals to teams without a form are then saved until the form is uploaded, as before.

### Only live networks can be claimed; a button for the launch reset
1. **Join new groups** (`/app/groups`) now lists only networks staff have switched live; draft networks no longer show.
2. **Actions → Server task:** run the launch reset from GitHub without SSH. "launch-reset-preview" shows what would be cleared; "launch-reset" backs up the database on the server first, then clears all member, team, referral, billing and demo data (staff accounts, industries, networks, places, pages and settings stay). It only runs when the site's domain is typed in "confirm".

### The fee now starts after a city's first closed referral (all networks, real estate included)
1. **Default everywhere:** a city's Platform Usage Fee starts on the 1st of the month after its first closed referral (and never in its free days). From then on it is the same flat monthly amount, billed on the 1st, however many deals close. Admins can still switch a network to "first accepted lead".
2. **Existing cities:** a city whose fee started on an accepted lead but that hasn't closed a referral yet goes back to free until it does; a city that already closed one keeps (or gets) a start date. Invoices already issued stay.
3. **Wording, across the site, app, emails, help articles and AI answers:** "Free until your first closed referral. Then a flat $149 a month per city, billed on the 1st: the same however many deals you close, and never a share of any commission or referral fee." No wording suggests a payment per deal or on a closing. Published pages still showing the old rule get the new copy (a new page version each).

### Fix: broker office said "no permission"
1. Brokerages carried over from before broker accounts had no login linked, so their broker opening /broker/office got a 403. Each now gets one: the broker's existing account (matched by email, on first visit or by the migration) or a new verified account they set a password for with "Forgot password".
2. Opening the broker office signed in as someone who isn't a broker (often the team's own login in the same browser) now explains that, with "Sign out and sign in as the broker", instead of a 403.

### What the fee is for, said plainly; two new fee options per network
1. **"You’re paying to own your city, not for leads."** Highlighted on the Pricing page (under the price), each industry's pricing and join pages, the home page, every network page, the claim/join box and the Billing page, with a new FAQ answer: "Why pay if a lead doesn’t close?". Published pages get it added once as a new version (roll back from Admin → Content).
2. **Fee starts on: first accepted lead (default) or first closed referral** — a network setting. Licensed industries (real estate, mortgage, insurance and other restricted industries) are always "first accepted lead", and the setting is locked there: a platform fee that starts on a closing can look like an unlicensed referral fee. Real estate is unchanged.
3. **A month with no accepted referral in a city is free** — a network setting, on by default outside licensed industries; off in licensed ones until counsel agrees. The invoice shows the line as free with the reason.

### Fix: sending a referral "broke" (page not found)
1. **Notify and save / Save and wait** (the receiving team has no referral form yet, or no team holds the city) saved the referral and then opened Drafts, which only existed when AI intake was switched on: everyone else got "page not found". Drafts now always opens and lists referrals saved to send later; the AI tools (forwarding, voice notes, card scans) still show only when AI intake is on.
2. **Real estate: the agreement no longer opens for an incomplete referral.** Required questions are checked first and highlighted. If sending fails for another reason, the agreement window closes so the error on the form can be seen (it used to sit hidden behind the window, so "Sign and send" seemed to do nothing).
3. The city picked stays shown in the city box.

### Security updates
1. Laravel 13.44 → 13.46 (open-redirect bypass, X-Forwarded-Prefix injection, validation memory exhaustion) and Guzzle 8.6.0 → 8.6.5 (header parsing, proxy credentials), with Symfony 7.4.26 patches.
2. `spomky-labs/cbor-php` 3.5.0 and `web-auth/webauthn-lib` 5.3.18 (passkeys: memory exhaustion, attestation chain bypass), advisories of 4–5 Dec 2026.

### Daily team report email, cleaner on phones
1. The four figures are now a 2×2 grid of equal-size boxes (they were squeezed into one row and wrapped unevenly on phones).
2. Each referral is a stacked row: client, city and status on the first line; who sent it, to whom, and how many days on the second. The five-column table ran its headings together on small screens ("Sent by To").
3. Section titles read "Sent" and "Received"; consistent side padding throughout.

### Security
1. `web-token/jwt-library` (used for push notifications) updated 4.2.7 → 4.3.1 for advisories published 29 Nov and 4 Dec 2026 (token forgery and CPU exhaustion with forged tokens). 4.3 moves the RSA1_5 and "none" algorithms into their own packages, which are now listed but not used.

### Celebration posts on the platform's social pages
1. **Drafted automatically** each morning (14:20 UTC) for live, listed networks in open (Tier A) industries: in the first week of a month, last month's **top referral senders** and **top closers** (top 3 each), and a **milestone** thank-you when a network's closed referrals pass 10, 25, 50, 100, 250 … (the highest new one only). None in restricted industries: a public ranking by referral counts could look like a reward for referrals (RESPA section 8).
2. **Design:** one modern branded design in three sizes, square 1080×1080 (Facebook), portrait 1080×1350 (Instagram) and story 1080×1920, plus a **12-second reel** (H.264, 9:16) for YouTube Shorts: the title rises, each team's card slides in, then the call to action. Rendered on the server with librsvg and ffmpeg (ffmpeg added to the Docker image).
3. **Owner approval:** network owners get a notification and review drafts on the new **Social posts** page (owner menu): preview every format and the reel, edit the caption, **Approve and post** or **Reject**. No platform approval is needed. Drafts expire after 14 days.
4. **Publishing:** approved posts go out on the platform's Facebook Page (square image), Instagram (portrait image) and YouTube Shorts (reel), oldest approval first, at most 3 a day per platform and 2 hours apart (both adjustable). Failed attempts retry up to 3 times. Featured teams are told, with a link to share.
5. **Admin → Social media:** connect the Facebook Page + Instagram (Meta sign-in) and YouTube (Google sign-in) with "Connect" buttons, enter app keys (stored encrypted), pause all posting, set the pace, and **pause, resume, retry or pull** any post. Pulling a published post takes it down on Facebook and YouTube; Instagram's API doesn't allow removal, so the admin is told to delete it there.
6. **Privacy:** teams can turn off "may name our team in public celebration posts" in Team settings (on by default). Posts show team names, cities and counts only, never client details or referral fees.

### Team performance report for every network
1. **New page: Team performance** (`/app/group/{network}/team-report`, in the owner menu). One row per team: cities, active or inactive, referrals sent (closed, open, closure rate) and referrals received (closed, open, closure rate).
2. **Search** by team or city; **filters**: sent no referrals, received no referrals, most sent, most received, highest closure rate; **state** filter; **dates**: presets (now including This quarter) or custom from–to.
3. **Exports:** a branded landscape PDF (header, summary tiles, top 5 teams, full table, page numbers, how it's counted) and CSV, both following the filters on screen.
4. **Who sees what:** network owners and platform staff see every team. A member of a team in the network sees only their own row and rank; the Performance page lists their rank in each network this month, with a link to the report.
5. **Counting:** by the day a referral was sent; "not a real client" and withdrawn referrals are left out; "sent" never includes website leads. Closure rate = closed (confirmed) ÷ finished (closed, lost, declined or expired). In restricted (Tier B) networks the rank and top teams use service quality only, never referral counts. No client details or fees appear anywhere in the report.

### Pricing boxes centred
1. Pricing plans on CMS pages (the Pricing page, industry pricing pages) now sit centred in the row, with the section heading and intro centred above them. Text inside each box stays left-aligned. Before, one or two plans sat against the left edge of a three-column grid.

### Monthly referral minimum, and the fee extension
1. **Minimum referrals a month per network** (group setting, default 1 for every existing group; 0 = no minimum). Restricted (Tier B) networks never have one: a referral quota there could count as a thing of value for referrals (RESPA section 8). Counted: referrals a team sent in that network in the calendar month, not from the website and not found to be "not a real client". Checked from the first full month after a team takes a city (teams holding cities now: from next month).
2. **Reminders** to the team owner and members while behind: on the 21st (email and app) and 2 days before the month ends (email, SMS and app).
3. **On the 1st, a team that sent fewer becomes inactive in that network only** (other networks and its login are unaffected):
   - referrals not yet accepted pass to the backup at once; accepted ones carry on;
   - new leads go to the backup; senders see "[Team] is inactive in this network right now" (never the reason). With no backup, senders choose a nearby team or **Save and wait**, and are told with a "send now" link when someone can take the city (reactivated, a card added, a backup joins or a new team claims it);
   - every lead it misses is listed on its dashboard with the reason, and it's told each time;
   - its Platform Usage Fee in that network pauses (those days aren't billed) and resumes when reactivated;
   - it can still send referrals.
4. **Group owners and admin** see teams behind this month and inactive teams (with missed leads) on the group's Referrals page, and **reactivate** (checked again from the next full month) or **release the cities** so another team can claim them.
5. **Platform Usage Fee:** the small-group exemption is gone: every network charges the same way. New **extension**: a team with no accepted lead by the end of its free days gets 30 more free days (group setting); a lead accepted in them starts the fee when they end, and after that it stays free until the first accepted lead. Teams are told when the extension starts. A city whose team is inactive in the network isn't asked for a card.

### Referral fee statements and payment tracking
1. **Statement by email at closing.** When a Won close is confirmed, the fee statement (PDF) is emailed to both team owners and, in real estate, both brokers, besides the in-app notices.
2. **Real estate fees are brokerage to brokerage** on the statement: the receiving brokerage pays the referring brokerage (each with its broker and the team it's for).
3. **Brokers track payments in the broker office:** each fee with its statement; the paying broker marks it paid (with a payment reference), the referring broker marks it received. Team owners and assistants can still do it from Earnings.
4. **Reminders for unpaid fees:** on the due date and 7 days late (to the paying team), then 14 days late (also the paying broker by email, and the referring team, which can raise a dispute), then 30 days late (also the network owners and the referring broker). A missed day never sends two at once; a fee marked paid counts as received after 14 days unless disputed.

### Encouraging referrals
1. **Your referrals** on the dashboard (once the team holds a seat): sent this month and all time, accepted, referral fees received and on the way, the Top Referrer badge when held, and the team's place on this month's board. Plus the member's **refer-by-email** address with a Copy button: forward any email about a client and a draft referral is made to check and send.
2. **Earnings calculator** (dashboard and Earnings): referrals a month × how many close × the other side's average earnings × the fee, starting from the network's default fee. An estimate; fees are agreed between the two sides.
3. **Leaderboards: "This month so far"**, live, next to last month's frozen board and all time.
4. **Monthly "Who do you know?"** (the 3rd, 15:10): every member of a team holding a seat is asked who they know who needs a pro elsewhere, with a link to send, what their team sent last month, the network's referral fee where it has one, and their refer-by-email address. Members can turn it off (Settings → Notifications). Restricted (Tier B) networks never mention counts or fees.
5. **Broker earnings** in the broker office: fees received this year and all time, expected, owed to others, referrals sent, and the same per team.

### Brokerage accounts, each brokerage's own referral form, and the broker office
1. **One referral form per brokerage.** Real estate agreements are signed on the receiving team's brokerage's own form (versioned). State and city forms are gone, and admin no longer uploads forms: Admin → Referral forms is now a read-only list of brokerages, their broker, teams, form and how many teams are waiting, filtered to those with no form. Brokers' existing forms move to their brokerage.
2. **Broker accounts on apply.** When a team gives its brokerage, the broker gets an account (one per broker email; later teams naming the same broker join the same brokerage) and a welcome email at once, with a link to set a password. Brokers who aren't on a team sign in to their broker office.
3. **Broker office** (/broker/office): their teams (approve, decline, or withdraw an approval with a reason; new referrals to a withdrawn team pause), referrals their teams sent and received, agreements waiting for their countersignature (countersign, reject, or give a revised form, as from the email link, which still works), every signed agreement with its PDF and form, referral fees between their teams and others, and their referral form (upload, replace, history). The first visit opens on the form while there isn't one.
4. **Teams can always claim cities.** A team whose brokerage has no form yet can't be sent referrals: the send page says "Referral form isn't in place yet" and offers **Notify and save**, which saves the referral as a draft and tells the receiving team's owner (in the app) and its broker (email). When the form is uploaded, everyone waiting is told and can send from their saved draft. The team's Brokerage page shows how many teams are waiting.
5. **Who uploads:** the broker (office, approval page, or a revised form on one referral) or the team owner (Brokerage page). When a team owner uploads it, the broker is told and can replace it; the broker still countersigns every agreement. Uploading the form at approval is recommended, not required.
6. **Reminders:** brokerages with teams but no form are reminded weekly (broker by email, team owners in the app), with the number of teams waiting.
7. If a referral passes to a backup whose brokerage has no form, its agreement waits ("no form"), the backup is asked for the form, and the agreement is redone once it's uploaded.
8. Demo real estate teams get a demo brokerage with a sample form.

### Real estate referral agreements on the local broker's form, countersigned by both brokers
1. **Referral forms** (Admin → Referral forms): the form a local broker uses, for a state or one city (a city's own form wins), per real estate network, versioned. One list of every state, with which are open and which have teams waiting for a form; upload or replace in one step (PDF), retire, download.
   - Brokers give their form when they approve a team, if that state has none (required then).
   - **No form, not open:** a city with no form can't receive real estate referrals yet. There is no national fallback form.
2. **Sender signs to send:** "Review agreement and send" shows the agreement (the two brokerages through their agents, the client, the fee, the receiving city's form, Team to Team's role) and the form; typing a name and agreeing signs it, and only then is the referral sent. If anything changed while they read (another team, another fee), they're asked to read it again.
3. **Receiver signs to accept:** "Sign and accept" in one step; the client's contact details show only after it.
4. **Brokers countersign by email link:** the receiving broker countersigns, rejects with a reason, or uploads their own form for this referral (their signature; both agents then sign again, and can keep working meanwhile); then the referring broker countersigns or rejects. Reminders on days 3 and 6, then both teams and the group owners are told.
5. When everyone has signed, the signed agreement (with a certificate of all four signatures) and the form go by email to both agents and both brokers, and are on the referral.
6. If the referral passes to the backup, the agreement is redone for them and the sender confirms it before they can accept. Every earlier version is kept.
7. The client's consent now says their agent's brokerage may receive a referral fee from the brokerage that helps them (real estate only).
8. Demo real estate teams get a sample form for their state, and demo brokers (at .invalid addresses) get no email.

### Card before more leads
Once a city's Platform Usage Fee has started and there's no card on file (with payments switched on):
1. The team gets 7 days to add one (a group setting), with a reminder every 2 days and a banner on its dashboard. Leads keep coming meanwhile; the first lead is always theirs.
2. After that, new leads for that city go to its backup team (and are listed as missed) until a card is added; adding one restarts them at once. The team isn't locked: it can still log in, send referrals and work its clients.
3. With no card for the group's release days (30) after the pause, the city is released to the backup or the waitlist.
4. Days without a card aren't billed: the fee is billed from the day the card is added. A card that's on file but fails still follows the payment grace and lock rules.
5. A daily job (`t2t:billing:card-check`, 09:20) does the reminders, pauses, resumes and releases.

### Platform Usage Fee: free to join, pay only once a lead comes in
1. **One simple fee.** The platform fee is now the **Platform Usage Fee**: $149 a month per city by default in every industry (founding price the same by default; a group can set a lower one, locked while the team holds the seat), set per group. Yearly (2 months free) and multi-city discounts stay.
   - Joining is free and needs **no card**, in every group.
   - Nothing is charged for a city's first 60 days, and nothing after that until the team **accepts its first lead** there. From then on it is a flat fee every month (by the day for a part month).
   - The team is told when its first lead arrives (when the fee will start, and to add a card), and 14, 7 and 1 days before the free days end where the fee then starts. Nobody pays while a group has fewer than its small-group number of teams. A group can switch the fee off.
2. **Removed:** the "no fee while you send referrals" waiver (look-back, minimum, reminders), the per-referral platform fee ($250, its admin switches and rules), and the network brokerage with its 5% network fee. The platform now never takes any share of a referral fee: earnings, statements, the referral ledger and CSVs show the full referral fee.
3. **Platform Terms** replace the Network Broker Agreement: brokers accept short terms with no fees (Team to Team is a software provider only; referral fees go brokerage to brokerage). Admin → Platform terms records the attorney's approval (draft until then).
4. **Referral quality:** warnings at 2 not-real clients and the quality score stay. At 3 in 90 days the group owners are asked to **review** the team (dismiss, or remove it from the group); there is no more fee "pause".
5. **Website copy:** home page (new "Pay nothing to join. Pay nothing until a lead comes in." band, "Claim your city free"), pricing, FAQ and answer-engine facts, help articles, the Terms draft, claim pages (a "You pay nothing today" panel instead of a card form), the directory, network pages, footer, sign-up and pre-launch pages. Published pages still showing the old fee wording are refreshed once (as new versions you can roll back).

### Platform fee card: nothing about qualifying referrals in free networks
In a free network the dashboard's Platform fee card now just says "No platform fee · This network is free to join", without the lines about referrals waiting and days covered, which only apply where there is a fee.

Also: `ws` 8.22.2 → 8.23.1 (a high-severity advisory published today, GHSA-37g9-w4hg-h9qr; it comes in through @laravel/multiplex).

### Brokers and joining (real estate), free to join
1. **Broker approval** for industries that need it (on for residential and commercial real estate and land; a switch on each industry).
   - Applying: the team gives its brokerage, broker's name and email, and the broker's licence number and state (once).
   - Once a super admin or the group owner approves the seat, the broker is emailed a secure link (valid 7 days; reminders on days 3 and 6; the team owner can send it again, with a fresh 7 days).
   - The broker's page shows the team, its cities and the master Network Broker Agreement; approving is a typed signature with consent (time, IP, device, agreement version and a fingerprint of the wording are kept); declining asks for a reason.
   - Until approved, the team only sees its new **Brokerage** page (plus settings and clients it already accepted), and its city's referrals go to the backup team. A new team's city is held 14 days, then released.
   - **Changing brokerage:** the owner gives the new one; the old broker is emailed that the team has moved; new referrals pause until the new broker approves; the city is not released meanwhile.
2. **Network brokerage** (Admin → Network brokerage): Red Rock Realty's details, the network fee (5%) and default referral fee (25%), and the master agreement wording, shown as "Draft, awaiting attorney approval" until a super admin records the attorney's approval of that version.
3. **Free to join** (a group setting, on for every group): no card when claiming and no monthly platform fee. Turning it off brings back the paid settings.
4. Demo teams in real estate come with an approved broker; a daily job (`t2t:brokers:tick`, 10:05) sends reminders, expires links and releases held cities.

### Team report: professional redesign, network by network
1. **Email** rebuilt as a proper report: dark header with the date, four totals (out, in, closed won, need attention), a "Needs attention" list, then **each network** with its own Out and In tables (client, our member, the other team and their member, a coloured status, days), "Since yesterday" (up to 8), and one "Open full report" button. Email-safe layout for Gmail, Outlook and phones. Built for each person, so their own referrals read "You" and times are in their time zone.
2. **Page** redesigned: total cards, then a card per network with an Out / In switch, a coloured stage bar with counts, and a clean table (cards on phones). "Needs attention" and "Last 24 hours" (first 8, "Show all") on the right; on phones attention comes first.
3. **Fixed status colours:** amber waiting to accept; blue, violet, teal and indigo for a network's working stages in order; green won; grey lost or not taken.
4. **Export CSV** with the same filters (no contact details; cells that would run as spreadsheet formulas are made plain text).
5. Short flags in tables ("Reply due in 5h", "Over time (limit 7 days)"); the longer wording is in Needs attention.
6. The team report page is now in the screen checks (`app-team-report`), with today's date and "… ago" times masked so the check doesn't change every day.

### Team report: every referral out and in, daily at 7am
1. **New page, Team report** (`/app/team/report`), for team leaders and assistants (in the menu and on the Team page).
   - **Referrals out:** who on the team sent it, to which team and who there has it, where it stands now, and for how long.
   - **Referrals in:** which team sent it and who, who on our team has it (or "Not accepted yet"), where it stands, and for how long.
   - Tiles: open now, waiting to accept, in progress, closed won (and lost) in the period, and how many need a look.
   - Open referrals by stage, with a click to show one stage. Statuses: waiting to accept, the network's own stages, then won, lost, declined or not accepted in time.
   - "Needs a look" flags: reply due within a day, first contact overdue, too long in a stage.
   - "In the last 24 hours": sent, accepted, declined, passed on, stage moves, closes confirmed or disputed, marked not real.
   - Filters: last 7, 30 or 90 days (for finished referrals; open ones always show), network, team member.
2. **Daily email at 7am** in each leader's and assistant's own time zone, on by default ("Team report at 7am" in Notifications to switch off). Same content: totals, since yesterday, and the open referrals out and in (up to 25 each). Clients by short name only, never contact details. Not sent when the team has nothing open and nothing changed. Sent once a day (`team_report_sends`); the job runs hourly (`t2t:team:daily-report`).

### Library updates (November)
1. **Website libraries:** the 13 updates from Dependabot PR #159 (all within their current major versions).
2. **Server libraries:** the minor and patch updates from PR #160, including Laravel 13.44.1, Octane 2.26, Inertia 3.8, Fortify 1.44, Sentry 4.31, spatie/laravel-permission 8.5.1 and the AWS SDK.
3. **Held back for a separate task:** spatie/laravel-activitylog 5 and Symfony 8 (http-client, mailgun-mailer, yaml). They're new major versions; the activity log one changes how admin actions are recorded and needs its own check.
4. **Test fix:** a feed digest test failed on Mondays after 07:30 (it counted an earlier post); it now moves at least two days on.
5. **Dependabot:** server updates now come grouped for minor and patch versions, with each major version in its own PR.

### Platform fee: free while you share (replaces the monthly sharing reward)
1. **New model.** Each seat has a monthly platform fee (default $49). There's no fee on any day the team has sent the group's minimum of qualified referrals (default 1) in the group's look-back days (default 60). A qualified referral is one the other team accepts and contacts, and nobody marks "not a real client". A referral still waiting on the other team counts while it waits (up to 14 days).
2. **Charged by the day.** Billing is still monthly in arrears, but it checks each day, so a team pays only for the days it wasn't covered. The invoice line says how many days were charged and why the rest were free.
3. **Group settings (super admin, per group and in bulk):** platform fee, founding price, free days for a new team (default 60, replaces the trial in months), minimum qualified referrals, look-back days, reminder interval (default 20 days), and "no fee while the group has fewer than N teams" (default 5, 0 = off). Fields left out of a change keep their current values.
4. **Reminders.** A new daily job (09:15) emails and notifies the team:
   - every N days since its last qualified referral (or since it took the seat): where it stands and the date to send by;
   - 7 days before the fee would start: a last-chance reminder;
   - the day the fee starts: one notice, until the team sends again.
   Each is sent once. Not sent for yearly plans, small groups or paused teams. The old free-days-ending emails now go only to groups where sending doesn't waive the fee.
5. **Small groups.** While a group has fewer teams than its number, nobody in it pays, in any tier.
6. **Yearly plan kept.** It's a flat price paid in advance (12 months less the months free) and isn't waived; referrals no longer add a credit.
7. **Tiers unchanged.** Waiving the fee for sending is only possible in Tier A (real estate included). Tier B and C groups get the free days and the small-group rule, and pay the fee after that.
8. **Pauses.** Three "not a real client" marks in 90 days now pause the fee waiver in that group (same lift, keep and remove actions for owners).
9. **Screens.** Dashboard and Billing page show each seat's status ("No platform fee until 9 May ✓", "$49 a month platform fee applies", referrals waiting). Join, invitation, offer, group and directory pages show the free days and the group's own rule. Admin group pricing has a "No fee while sending" section. The per-referral fee card is now titled "Platform fee on referral fees" so the two aren't confused.
10. **Copy.** Pricing, FAQ/AEO answers, help articles, terms draft and notifications describe the new model. Saved pages that still say "{trial_months} months" now read as free days.
11. **Migration.** Adds `fee_reminders`, converts every group's trial to 60 free days, adds the new settings and moves groups still on $25 to $49.

### Referral quality: fair pauses and a public track record
1. **Pauses count per group.** Three "not a real client" marks in 90 days pause the sharing reward only in the group where they happened. The team's seat and the referrals it receives are not affected.
2. **Polite messages.**
   - After the 2nd mark, the sender gets a friendly heads-up to check client details first.
   - After the 3rd, the reward pauses. The message gives the date it ends and says the seat isn't affected.
   - Owners get a neutral note: "No action is needed". The old "keeps sending clients who aren't real" wording is gone.
3. **Owner and super admin actions.** The group's Referrals page has a new "Sharing reward paused" list with three actions:
   - **Lift pause:** needs a reason, can be used any number of times, and restarts the count.
   - **Keep paused:** the pause ends on its own date.
   - **Remove team:** needs a reason; the team's seats are released and offered to the next teams.

   Every action is recorded in the activity log.
4. **Repeat pauses.** A second pause within 12 months asks the owners to review the team. A third pause also alerts the super admins.
5. **Referral quality in the trust score.** It's a new 6th part (weight 10, adjustable on the Trust page): referrals the team sent that were real clients, out of those accepted. A referral waiting on the owner's review counts as real until decided.
6. **Track record panel on team profiles.** A new panel shows six tiles: Trust score, Closing rate, Responds on time, Referral quality, Rating and Referrals closed. There is no "Verified" tile, because every team is verified before it joins. Each tile has its "x of y" counts and a line on what it means. Rates show after 3 referrals and say "New" before that.
7. **Performance page.** Each trust part now shows "x of y". Each group shows how many referrals were marked not a real client in the last 90 days, out of 3.

### Sharing reward (replaces the free extension)
1. **Sharing reward.** The old "free extension" switch is renamed and changed. A team that sends at least one good referral in a month gets its seat in that group free the next month. It's one free month at most each month, however many referrals the team sends. A good referral is one the other team accepts and contacts, and that nobody marked "not a real client". Annual plans get the month as a credit (1/12). The old "a month with no referrals is free" rule is gone.
2. **Defaults.** Seats are $25 a month (seat and founding price) in every group. The sharing reward is on in every Tier A group, and Tier B and C groups can't turn it on. A migration applies this to every existing group.
3. **The same words everywhere.** The join, invitation and waitlist offer pages all show: "Sharing reward: send at least one referral in a month that the other team accepts and contacts, and your seat is free the next month. One free month at most each month, however many you send." Updated to match: home page, pricing section, FAQ/AEO facts, terms draft, trial reminder emails and the free-month notification.
4. **Warning before accepting.** "Accepting counts toward your closing rate. If you can't help this client, decline: declining on time doesn't lower your score."
5. **"Not a real client".** Within 30 days of accepting, the receiving team can mark a referral not real. It gives a reason and says what it tried. The referral closes, doesn't count against the receiver's closing rate or trust score, and earns the sender no reward. The sender can ask the group owner to review once. The owner sees the request on the group's Referrals page and chooses Reinstate or Uphold.
6. **Sent-referral quality.** If 3 of a team's referrals are marked not real in 90 days, that team's sharing reward pauses. The team's leader and the group owners are told, and the owners can remove the team.
7. **Dashboard line.** Each group shows either "Send 1 good referral this month to make next month free" or "Next month is free ✓", or a note if the reward is paused.
8. **Tiers in admin.** The Industries list shows "Tier A · Open / B · Restricted / C · Directory only" with what each means. The Groups list has its own Tier column.

### Fee wording
- The site footer and the Groups page no longer say "We never take a share of your commission". They now say: referral fees are paid team to team (broker to broker in real estate); we charge a monthly seat fee and, where it applies, a flat platform fee when a referral closes.

### 1-month trials, card on every claim, platform fee charged straight away
1. **Every group's free trial is 1 month** (existing groups changed; new groups start at 1). Copy reads "1 month" / "First month free".
2. **A card is also needed to accept a seat invitation or a waitlist offer** (when payments are on), with the same card step as claiming; a saved card is reused.
3. **Platform fee default: a flat $250 per Won referral** in every industry where a platform fee is allowed (tier A). It switches on when a super admin unlocks platform fees (Admin → Industries), for approved industries. Only a super admin can change it: per industry, or per group on the group's Pricing tab (its own flat amount, a percentage of the referral fee, none, or back to the default). Group owners can't.
4. **Charged at once**: when the referring team confirms it received its referral fee, the platform fee is charged to its card on an invoice of its own (no longer waiting for the 1st). A fee marked paid counts as received after 14 days unless the referring team reports a problem.
5. **Unpaid platform fee locks the team**: a failed charge is retried; still unpaid after 7 days, the referring team (leader, assistants, members) is locked out like an unpaid seat, with the charge and a pay button on Renew. Paying unlocks at once.

### Card when claiming, free extension, locking unpaid teams, logo in emails
1. **Card when claiming a city.** When payments are switched on, the claim page asks for a card (saved with Stripe, nothing charged today) and says the price, the trial, and the date of the first charge if approved today. A card already on file (the team's, or its company's) is shown and reused; "Use a different card" replaces it. Each city is still its own seat with its own trial, price and status, billed together once a month.
2. **Free extension** (was "value guarantee"): any month with no referral offered to a seat is free. Off by default for new groups; groups that already exist keep their setting. Turn it on per group in Admin → Groups → a group → Pricing. Customers never see the words "value guarantee".
3. **Unpaid teams are locked.** After the grace days, an unpaid seat goes inactive and its new referrals go to the backup team (as before). When every seat a team holds is inactive, the whole team (leader, assistants and members) is locked out until it pays: they see only **Renew**, Billing, their settings, and the clients they had already accepted. Renew lists the inactive seats (and when each would go to the next team), **"You missed N referrals while inactive"** with each one, and a Renew button per unpaid invoice. Members are told to ask their leader. Paying unlocks at once.
4. **Logo at the top of every email** instead of the words "Team to Team Referrals" (which stay as the image's alt text).

### Admin referral reports, group status tabs, cities that can join
1. **Admin → Referrals** (was "Network CRM"): S/N, date, lead name, network, city, referred by (team and person), referred to (team and person), lead status, GCI received, referral commission (with its status) and platform earnings, with totals for the filters. Super admins see full lead names; their exports are logged. Others keep the short name. Export all, or any date range, as CSV.
2. **A group's Referrals page** (Admin → a group → Seats → "Referrals and export", and for group owners on their group page): the same list, totals and export for that group. The groups list has a Referrals count per group.
3. **Groups list tabs**: Live and active (opens first), Draft, Closed, All.
4. **Cities that can join** (a group's Seats tab, and owners' group page): all cities by default, or only the cities chosen state by state (tick several, search, select all, remove). Teams elsewhere can't apply; the group's public page and the apply page say which cities are open. Teams already holding seats elsewhere keep them (a note says how many).

### How teams share referrals, and personal emails
1. **Team → How new referrals are shared** (the leader picks one; the others see it):
   - **Open to everyone (first to accept)**, the default: everyone is told, the first to accept gets it.
   - **Take turns (round robin)**: one person at a time, in order; each new referral starts with the next person. When a turn runs out it moves on; after everyone has had a turn it is open to the whole team and the leader is told.
   - **Leader assigns**: only the leader and assistants are told; members see a referral only once it's given to them.
2. **Time members have to accept**: set by the leader (15 minutes to 12 hours), by default a quarter of the network's response time (6 hours when it's 24). Open to everyone: the leader is told when it runs out with nobody accepting (it was halfway before). Take turns: it is the length of each turn.
3. A member on their turn sees "It's your turn on this client until 3:30 pm".
4. **Emails open with a plain "Hello Priya Shah,"** instead of a bold "Hello!".

### Prospect feedback, part 2: teams share referrals
1. **Everyone in the team hears about a new referral** (email, text, in-app and push, by each person's settings). Each person's one-tap Accept link is their own, so whoever taps first gets the client.
2. **Leader nudge.** Halfway to the response deadline, if nobody in a team of two or more has accepted, the leader is told (new notification "No one in your team has accepted yet").
3. **Assign to a teammate.** On a waiting referral, the leader or an assistant can pick a teammate and Assign: it is accepted for the team in that person's name, and they are told ("A referral was assigned to you").
4. **The person working a referral gets its messages and reminders**: messages from the sender, update nudges, first-contact and stage reminders go to the teammate who accepted it (the leader when nobody did). Members can only work referrals they can see.
5. **Team performance** (Team and account → Team performance, leaders and assistants): offers, accepted, waiting and missed for the last 30 days, 90 days or 12 months, and for each member: accepted, typical time to accept, still open, closed won, closing rate, value closed, referrals sent and fees earned.

### Prospect feedback, part 1: property address, member privacy, nearby teams
1. **Address of the home they're selling.** On real estate referrals, choosing "Selling" or "Both" now asks for the home's address (required). It is private: the receiving team sees it only after accepting. Saved property forms get it as a new version (roll back from the form builder if needed).
2. **Show-when questions.** Admins can now set any question to appear only for certain answers to an earlier question ("Only when Buying or selling? is Selling"), in Admin → Industries → form. The send form, the public request form, the chat bot and the API all follow it.
3. **Team members see only their own referrals.** Leaders and assistants still see everything. Members see referrals they sent, referrals they accepted, and new offers waiting for the team. This applies to the inbox, sent, pipeline, message search, earnings and the API. Only leaders and assistants can decline (declining passes the client to another team), and the fee export is for them too.
4. **First to accept gets it.** If two teammates tap Accept at the same time, only one gets the referral; the other is told a teammate took it. The referral page shows who accepted.
5. **Nearby teams.** When no team holds the client's city, the send screen lists nearby teams nearest first (up to 5), with a "Search within 100 / 150 miles" button. The receiving team sees "The client is in Saint George, UT, 17 miles from your seat". Admin → a group → Seats lists the cities without a team that members sent referrals from: seats worth filling.

### My groups, and pending applications for admins
1. Member menu, Network: a new **My groups** page lists every network and city your team applied for, with where each stands (waiting for approval, seat holder, backup, waitlist, not approved), the dates, and when a free trial ends. After applying, you land here.
2. **Groups** is now **Join new groups**. An "Applied" tag on a network links to My groups. The checklist's "Hold your first seat" opens My groups.
3. Admin → Groups: a note above the list with the number waiting and a link to each group that has some, and a "N to approve" tag beside those groups.
5. The member menu highlights only the page you are on (My groups no longer also lights up Join new groups).
4. Admin → a group: a banner with the number waiting and a **Review applications** button, and a count on the Seats tab.

### Back-office footer at the bottom of the screen
1. In Admin and the member area, the "Powered by" footer now sits at the bottom of the screen on short pages (like Apply for a city), instead of right under the content. Long pages are unchanged.

### Footer on the sign-in pages
1. Log in, sign up, check your email, password reset and the other sign-in pages now end with the same footer as the website (menu, © line, "Powered by").
2. Fixed the grey strip under the dark panel on those pages: two hidden helpers sat in the page grid and added an empty row.
3. The footer is one shared component (`components/site/SiteFooter.tsx`).

### Security updates
1. Symfony 7.4.24 (HTTP client, HTTP kernel, mailer, routing, serializer and related packages) and WebAuthn 5.3.17 (passkeys), fixing the advisories published 17–25 November. `composer audit` is clean again.

### Link preview card
1. A new card for shared links (`/brand/share-card.png`, 1200 × 630): the logo, headline and address are centred within the middle square, so apps that crop previews to a square (Slack, iMessage, LinkedIn on phones) show them whole instead of cutting off the left side. WhatsApp and others still show the full card.
2. A new file name, so apps that cached the old card fetch the new one.
3. Its source is `brand/social/share-card.html`; `node scripts/brand/share-card.mjs` redraws it.

### Website design, phase 2: detail pages
1. Network pages: the shared header with key facts (seats filled, "N months free, then $X/mo", Claim a seat or Invite only), and the network's rules as icon cards.
2. Team profiles: a header band with the team's logo (or initials), name, networks and badges.
3. City pages, industry-by-state pages and industry guides: the shared header with breadcrumbs; seat and request areas as cards; nearby cities and other industries as cards; the guide's call to action as the dark band.
4. Partner directory, partner city pages, each partner's page and Advertise with us: the shared header (the partner's logo beside its name).
5. Press, Status, Developers and Accessibility: the shared header.
6. Header and page body share one width on detail pages, so text lines up. On phones, a city's seat isn't boxed twice.

The reserve-your-city pages keep their own launch design.

### Website design, phase 1: one modern look across the main pages
1. Shared pieces for every public page (`components/site/Site.tsx`): a tinted page header with a label, large title and intro; section spacing; icon cards (numbered for steps); a dark call-to-action band; an accordion for questions.
2. Website pages built in Admin → Website (How it works, Pricing, About, Contact, Terms, Privacy) use them through restyled blocks: icon cards for features and steps, stat tiles, quote cards, an accordion FAQ, pricing cards with ticks (only a plan marked in Admin is "Most popular"), and the dark band for calls to action. Text and content are unchanged. Card icons are chosen from each card's title (e.g. "Claim your city" → map pin).
3. Find a pro: the search sits in the header; the four steps are cards; the answer engines quote is its own section.
4. Blog: category buttons in the header, the newest post as a large card, the rest as cards with a cover (the post's image, or a colour per category). Posts: an article header with author, reviewer and dates, a reading width, and "Keep reading" cards.
5. Industries: industry cards with their icons, grouped by family, with jump links.
6. Help centre: a large search in the header, topic cards with icons, popular questions as cards. Articles, topics, search and Contact support use the same header and reading width.

Phase 2 (network, team, city and partner pages; Press, Status, Developers, Accessibility, reserve pages) follows.

### Network directory redesign (/groups)
1. A proper opening section: headline, the live numbers (networks, industries, seats filled, cities covered) and one search bar with the city picker built in.
2. Industry chips with their icons replace the industry dropdown; the state filter stays next to them. Picking a city, chip or state updates the list at once.
3. Each network is a card: its photo (or a cover in its industry's colours with its icon), industry badge, name, two-line description, teams and states, "N months free, then $X/mo", and "Seats open" or "Invite only". Buttons: View network and Claim a seat. With a city chosen, the card shows that city's seat, with "Claim this seat" when it's open.
4. When no network is live yet, "Networks are opening" with a Claim your city button, instead of an empty list. When filters match nothing, a clear-filters prompt.
5. A "How a seat works" band in three steps, and "Don't see your industry? Request a network".
6. The summary that search and answer engines quote stays on the page, under "About this directory".

Test: tests/Feature/Network/DirectoryTest.php.

### Bigger logo on the website
1. The website, sign-in and sign-up pages show the logo larger: 48 px tall on computers (was 36), 40 px on phones and tablets. The header stays the same height.
2. Tablets (768–1023 px) now use the menu button, as phones do: the logo, six links and two buttons didn't fit on one line, so link names were wrapping onto two or three lines.
3. CI: the test server opens every page the speed checks measure once before they start. A cold first page had scored 0.76 against 0.99 warm.

### Account pages inside Admin for staff
1. Staff opening My account, Password and security or Notifications now stay in Admin (navy menu), instead of switching to the member area's look and menu. Members see them in the member area as before.
2. The account tabs no longer show a scrollbar on Windows.
3. The mobile number box shows "+1" without the flag, which Windows displayed as the letters "us".

### Side menu scrollbar
1. The admin and member side menus no longer show the browser's grey scrollbar with arrows. A thin bar in the menu's own colour appears only while the pointer is over the menu; the wheel, trackpad and touch scroll as before. Admin menu rows are a little tighter on computers, so more fit before scrolling.

### My account, and a tidier account menu
1. **My account** page (`/app/settings/account`) for members and staff: name, mobile and time zone save straight away. A new mobile is confirmed by a texted code when texting is on. A new **email** needs your password, then a link sent to the new address; it only changes when that link is clicked (24 hours, works once), and the old address is told. Every change is in the audit log.
2. My account, Password and security, and Notifications are one set of tabs.
3. The name at the bottom of the menu (Admin and the member area, computer and phone) is now one button: it opens **My account**, **Password and security** and **Sign out**. It replaces the separate Sign out and Security settings links.
4. The admin menu no longer shows numbers.

Test: tests/Feature/Identity/MyAccountTest.php.

### Sign out
1. **Sign out** button in Admin (under your name at the bottom of the menu, on computers and phones) and in the member area (under your name in the sidebar; on phones in **More**). Before, the only way to sign out was in the demo.

### Logo "2" missing on phones
1. The orange-blue "2" in the t2t logo didn't show in the admin header on phones. Two copies of the logo were on the page (one in the hidden computer sidebar) and shared the gradient the "2" is drawn with; the hidden copy's gradient draws nothing. Each logo now has its own. Test: resources/js/__tests__/logo.test.tsx.

### Admin menu on phones
1. On phones and tablets the admin menu is no longer a sideways-scrolling strip across the top. A **Menu** button opens the full menu from the left, numbered (1. Dashboard, 2. Industries, …), with the signed-in person and Security settings underneath. Tapping a page closes it.
2. The sidebar on large screens is numbered the same way, so the numbers match on every device.
3. A search button on phones opens the same search as Ctrl K on a computer.

### Brevo through its API
1. New email provider **Brevo (API)** (Admin → System → Email): paste a Brevo API key. Email goes over HTTPS, so it works on servers whose hosting company blocks the email ports. The From address must be a sender verified in Brevo. If Brevo refuses an email, its reason is shown (e.g. "Sender is not valid").
2. The SMTP option is now called **Brevo (SMTP)**.
3. No new package: a small mail transport built on Laravel's HTTP client (`app/Support/Mail/BrevoApiTransport.php`).

Test: tests/Feature/Platform/GoLiveKitTest.php.

### Provider settings take effect straight away
1. An email or storage provider saved in Admin → System is now used from the next request and the next queued job. Before, the app's long-running processes kept the settings they started with until the next restart or deploy (found on the cPanel server: Brevo was saved, but the test email still went to the log).

Test: tests/Feature/Platform/GoLiveKitTest.php.

### Faster pull-request checks
1. Lighthouse (page speed) runs on a pull request only when what public visitors see changes: public pages, shared components, styles, the build, or the SEO and page code. Admin, member-portal, server and deploy work skips it.
2. On pull requests it checks one page of each kind (9 on desktop, 5 on mobile), and desktop and mobile run side by side. The speed targets are unchanged.
3. Every public page (the old full set) is checked once a week on main (`.github/workflows/lighthouse-weekly.yml`, Sunday night UTC), and can be run by hand from Actions.
4. Screenshots, keyboard, installable-app and SEO checks run in their own job, as before.

### Go-live kit
1. **Brevo** is an email provider option (Admin → System → Email): paste the SMTP login and SMTP key from Brevo.
2. **Text messages on/off** (Admin → System → Text messages). Texts only go out when texting is on and Twilio is filled in. While it's off, nothing is texted and sign-up, sign-in and the getting-started checklist skip the "verify your mobile" code. Turning it on needs Twilio's details first; the change is audit-logged.
3. **Invite teams from a list.** On a group's seat map, upload a CSV (email, city, state, and optionally name; up to 500 rows). Each row is checked first: the city is matched, the seat is shown as open, taken or already invited, and bad rows are explained. Then "Send N invitations" sends the good ones, the same as one-by-one invites.
4. **Reset for launch.** `deploy/bin/reset-for-launch.sh` backs up the database, then clears every member, team, referral, billing, analytics and demo record and every non-staff account. Industries, groups and their prices, places, website pages, help, settings, templates and staff accounts stay. Industries the demo opened go back to draft; real compliance sign-offs stay. It refuses on a demo install and needs the domain typed to confirm. Every table is listed as kept or cleared, and a test fails if a new table isn't.
5. **CI tests run on MySQL 8.4**, the same database as production, so MySQL-only mistakes like the `key` one above are caught before merging. Locally they still run on SQLite. Running them on MySQL found:
   - **Taking a website page down failed** ("unpublished" didn't fit its column), and so did **a client saying they no longer need help** ("client_not_needed" didn't fit). A migration widens both columns.
   - **No referral agreement could be fully signed:** MySQL stores the agreement's text with its keys re-ordered, so the second signature's tamper check always failed. The check now sorts keys before comparing, and still accepts agreements made the old way.
   - Six tests that only worked on SQLite (key order in saved JSON, placeholder foreign keys, reading SQLite's own table list); fixed in the tests.

Docs: docs/operations/cpanel-setup.md ("Going live"). Test: tests/Feature/Platform/GoLiveKitTest.php.

### Fixes from the demo server
1. Admin → AI showed "Something went wrong" on MySQL: a query used the column name `key` unquoted, which is a reserved word in MySQL.
2. With two-step sign-in turned off for a demo, staff could not invite teams to seats; the invite check still demanded it.

### Filters in Admin → Industries and Admin → Groups
1. Industries can be filtered by search, status (live / approved, not live / draft, each with counts), compliance tier, family and licensing (incomplete / complete / none needed).
2. Groups can be filtered by search (name, industry or region), status (live / draft / closed, with counts), industry, tier and type (public / private / launch).
3. Filters stay in the address, so a filtered list survives a refresh or Back and can be shared. Each list shows "X of Y" and has "Clear filters".
4. Closed groups now show as Closed, not Draft.

Test: resources/js/__tests__/filters.test.tsx.

### Demo polish
1. Every password box (sign-up, sign-in, reset, confirm, security settings) has a show/hide button.
2. Mobile number boxes show the country (🇺🇸 +1).
3. The footer credit is centred, and can link just some of its words, such as the company name. Super admins set this in Admin → System → General → "Linked words".
4. On a demo install, the demo's sample networks are open, so /groups and its industry filter show them. This never happens on the real site.

Tests: FooterCreditTest, LaunchPolishTest.

### Admin two-step sign-in can be turned off for a demo
1. Two-step sign-in for admin staff stays required by default.
2. A demo server can turn it off with `STAFF_TWO_FACTOR=false`.
3. A super admin can switch it in **Admin → System → General → Admin sign-in**. The change is audit-logged, and the screen warns while it's off.
4. The cPanel demo settings turn on the one-click demo at /demo (`DEMO_INSTALL=true`). Test: tests/Feature/Identity/StaffTwoFactorTest.php.

### Sprint 54a (part 2) — Running on a cPanel server first
Docs: docs/operations/cpanel-setup.md. Tests: tests/Feature/Platform/GoLiveTest.php; the deploy rehearsal now also runs the cPanel set-up.
1. The same Docker deploy kit can run on an existing cPanel/WHM server (AlmaLinux, Rocky or CloudLinux 8/9) beside its other websites:
   - Apache forwards only this domain, with AutoSSL in front
   - the app listens on 127.0.0.1 only, and has its own MySQL in Docker
   - no virus scanner, to save memory
   - `server-setup-cpanel.sh install`, `switch-domain` and `undo-domain`
2. Deploys can use another SSH port and user (`*_SSH_PORT`, `*_SSH_USER`).
3. Caddy hands the app exactly one client address, the visitor's, read from the right of the proxy headers. Before this, behind Cloudflare the app would have seen Cloudflare's address, so every visitor would have shared one rate limit.
4. The CI rehearsal now runs on the cPanel MySQL set-up, and adds a deploy behind a proxy. It checks:
   - the page loads
   - one redirect from http to https, not a loop
   - nothing listens on public ports
   - the visitor's address is right and can't be forged

### Sprint 54a — Go-live: hosting, deploys, backups and monitoring
Tests: tests/Feature/Platform/GoLiveTest.php; the deploy rehearsal in CI (scripts/ci/deploy-rehearsal.sh). Docs: docs/operations/ (DigitalOcean set-up, deploys, runbooks, disaster recovery); ADR 0008.
1. A deploy kit for DigitalOcean (deploy/): one Droplet runs the production images behind Caddy and Cloudflare, with Managed MySQL and Spaces. A one-command server set-up: updates, Docker, swap, firewall, SSH lock-down, a deploy user and timers.
2. Deploys from GitHub Actions on every merge to main, to staging first when there is one:
   - images built once per commit
   - a database backup before every deploy
   - no downtime: the new web container takes over only once healthy
   - automatic rollback, including exactly that deploy's migrations
   - rolling back by hand is a re-run with an earlier commit
3. Backups to a bucket in another region:
   - encrypted database dumps nightly (35 days), monthly (13 months) and before each deploy (14 days)
   - a nightly mirror of files, keeping changed and deleted files for 90 days
   - a monthly automatic restore drill that proves they restore and records how long it took
4. Monitoring:
   - `t2t:health` checks the whole deployment (workers, scheduler, SSR, virus scanning, migrations, disk, backups)
   - a five-minute watch restarts a stuck web container and alerts by email and webhook after two failures, then again when it recovers
   - DigitalOcean uptime and resource alerts
5. `t2t:super-admin --show-link` creates the first admin before email is set up.
6. CI rehearses the deploy kit for real whenever it changes:
   - a first install on MySQL that requires primary keys
   - a deploy under load with no failed requests
   - three kinds of failed release, all rolled back cleanly
   - backups and the restore drill

### Simplification — an easier member area before launch
Tests: tests/Feature/Platform/SimplifyTest.php. Design: docs/design/information-architecture.md.
1. A simpler menu: five everyday places (Home, Inbox, Pipeline, Sent, Earnings) and the Send button, with everything else grouped under "More" (Network, Grow your business, Team and account, Help), closed until opened. It was 30 items in one list.
2. A menu that fits the role: Company, Billing, Integrations and the API show for team leaders only.
3. On phones, the fifth tab is now "More", a sheet with the same groups (notifications stay on the bell at the top).
4. One inbox: referrals, new leads from the public profile, drafts from forwarded emails, voice notes and photos, and open requests, with filters by kind. The badge counts what's waiting on you and updates as soon as a lead or draft is dealt with.
5. Activation in Admin → Growth:
   - the funnel from sign-up to first accepted referral (verified, seat, first sent, first accepted), with typical times
   - teams stuck for a week or more, by network and period
   - staff, demo and load-test accounts aren't counted
6. The first-run tour explains the one inbox.

### Sprint 53b — Installable app, load test and speed pass
Tests: tests/Feature/Platform/{InstallableAppTest,LoadTestingTest}.php; scripts/ci/pwa.mjs in CI. Reports: docs/performance/load-test-2026-11.md, loadtest/README.md.
1. Installable app:
   - a full manifest (name, shortcuts to Send, Inbox and Pipeline, screenshots, maskable icon) and full-screen mode with splash screens on iPhone and iPad
   - an install offer after a member's first referral (the browser's own prompt, or simple steps on iPhone and iPad), with "Not now" for 30 days
   - offline: member pages opened recently still open, including moving between them in the app; others show a friendly offline page; public pages, the admin and billing are never kept; signing out, or reaching a sign-in page, deletes everything kept
   - "A new version is ready — Refresh now" instead of changing under people's feet
   - iPhone push: the notification settings explain that notifications need the home-screen app, and the installed app offers to turn them on
2. Load test:
   - realistic k6 journeys (visitors and members together, with think time), a command that makes load-test members, and a way to let load generators past rate limits on staging only
   - the test found and fixed:
     - a network page that ran one query per filled seat
     - open places that ran up to about 150 queries
     - industry hubs not cached at the CDN (now cached and refreshed when published)
     - a logging setting that broke deprecation logging on PHP 8.4+
   - results and the capacity plan for 50,000 people at once, plus the distributed run for staging
3. Speed: Lighthouse now checks 23 public pages on desktop and 11 on mobile; all meet the budgets (desktop performance 96–100).

### Sprint 53a — Hardening: security review and accessibility
Tests: tests/Feature/Security/{AccessControlTest,HardeningTest}.php; accessibility and keyboard checks in CI. Report: docs/security/review-2026-11.md.
1. Security review (OWASP Top 10), with every finding fixed or recorded as an accepted risk; none high or critical remain:
   - an automatic check that every member route needs a signed-in active account and every admin route needs staff and a permission
   - a data-isolation sweep: an outsider and the owner of another network try every member route with other people's ids (over 400 requests); nothing is shown or changed
   - the admin copies of shared screens (applications, seat map, invitations, training videos, reports) now also require staff and a permission at the route
   - requests with someone else's id now answer "not found" instead of a misleading success; two crashes on the network owner's prospect screens fixed
   - per-IP limits on sign-in links, "This wasn't me" and partner sign-out; every request that changes something without signing in is rate limited, and CSRF exemptions are a reviewed list
   - HTTPS-only session cookies by default in production
   - /.well-known/security.txt with a new "Security contact email" setting
   - image uploads check the declared type as well as the content
2. Dependencies: every minor and patch update from Dependabot #115 and #108; patched minimatch and glob; dependency advisories now fail CI.
3. Accessibility (WCAG 2.1 AA):
   - axe-core checks on all 56 key screens (light, dark, phone) in CI; keyboard-only checks of the core journeys, visible focus and reflow at 320 pixels
   - contrast fixes: small grey text, red and blue badges, dark-mode status text, text on blue buttons in dark mode
   - buttons named by their visible words; a labelled colour field; underlined links in text; focus returns to "Ask Ally" when it closes
   - no sideways scrolling at 320 pixels on the home and sign-in pages
   - an accessibility statement at /accessibility, in the footer and sitemap

### Sprint 52b — Launch kit: usability tests, press kit, product tour, launch emails
Tests: tests/Feature/Platform/LaunchKitTest.php.
1. Usability tests (Admin → Usability tests):
   - invite a tester by email; they get a short script of real tasks in their industry's words (join and apply, send, accept and update a referral, check fees, invite a teammate, find a help answer)
   - tasks an industry's rules don't allow are left out (no fees task in restricted industries; no referral tasks in directory-only ones)
   - a test bar walks the tester through each task, with "I've done it", "I'm stuck" and "Give up"
   - it records where testers get stuck: 90 seconds on a page without progress, clicks that do nothing, form errors (field names only), asking for help, giving up; never what anyone types
   - each problem lands on a fix list once, counted per tester and family; severity rises when three testers hit it, and a fixed problem that comes back opens again
   - coverage per industry family against a target of three testers, and each tester's timeline
2. Press kit at /press:
   - live figures, the company boilerplate, key facts and the press contact (new "Press contact email" in Admin → System → General)
   - logos as SVG and PNG, with a ZIP of all of them
   - high-resolution screenshots and a one-minute product tour with a caption track, a transcript and a copy with captions burnt in for social media
   - in the sitemap, llms.txt and the footer, with VideoObject structured data; files are rebuilt with scripts/press/press-kit.mjs
3. Founding-member launch emails: three emails (launch day, day 3, day 7) as a draft Growth campaign, "Launch: founding members", for pre-launch reservations; nothing is sent until it's reviewed and switched on.
4. The live demo's team now always has a referral waiting and two moving through the pipeline.
5. The directory's opening sentence gets the grammar right for one network, industry or seat.

### Sprint 52a — Polish: home page, visual checks, tours, live demo, speed
Tests: tests/Feature/Platform/LaunchPolishTest.php; visual checks in CI (scripts/ci/visual.mjs).
1. The home page now follows the approved design, with real figures:
   - an industry finder ("What do you do?") and an example referral, labelled as an example
   - live figures: seats filled, industries, states, and a typical time to accept once there are enough referrals
   - the live seat map with an industry switch
   - every industry by family, and the final call to action
   - a no-sign-up "send a referral" simulation, clearly marked as one
   - the line through the example referral is now drawn in full
2. Visual checks in CI:
   - 56 screenshots of public pages, the member portal, the admin and the partner account at desktop width, plus key screens in dark mode and on a phone
   - each is compared with the approved image in tests/visual/baseline
   - a report (current, difference and new images) is attached to every run
   - intended changes: add the PR label "visual-ok" and commit the new images
   - every guided-tour step is checked against its page
3. A design check of every screen, with fixes:
   - the admin dashboard's out-of-date note is replaced by shortcuts to the screens staff may open
   - distinct icons for Network CRM and Reports
   - "Ask Ally" is a compact button on phones, above the portal's tab bar
   - partner stats sit two to a row on phones, with shorter labels
   - partner city pages get the grammar right for one advertiser
4. Guided tours (built in, no outside service):
   - a first-run tour of the member portal and of the admin, shown once
   - steps that aren't on screen are skipped
   - "Show me around again" and "Show tips and guided tours" under Help and support
   - partners get a short tour of their account
5. The live demo is never run on the real site, because it adds sample teams to real networks:
   - On a separate demo install (DEMO_INSTALL=true), visitors enter at /demo as a team or a network owner, with one click. The demo resets every hour.
   - Demo accounts can explore and work with referrals, but account, security, billing, team, API and integration changes are refused.
   - A banner reminds them nothing is sent.
   - Admin → System → General has a "Live demo" address (super admins only); once set, the home page shows "Try the live demo".
6. Speed:
   - Lighthouse performance budget raised to 95 on public pages (the help centre is now measured too)
   - portal and admin links load the next page ahead when hovered
   - the home page's figures are worked out once every five minutes in a fixed number of queries

### Sprint 48b — Ally, the AI assistant
Tests: tests/Feature/Support/AllyTest.php.
1. "Ask Ally" (bottom right of every public and member page):
   - an original avatar, the name Ally and "Your AI Assistant"
   - suggested questions, sources linked under each answer, thumbs up or down, "Talk to a person", start a new chat
   - keyboard and screen-reader friendly
   - the chat window loads only when opened, so pages stay fast
2. Answers come only from the help centre. For signed-in people they also use the facts of their own account, read-only:
   - members: team, seats and trials, referrals waiting for them, what they've sent, billing state, open tickets
   - partners: listing, billing, cities and waitlist, enquiries
   - never client names or contact details
   - buttons offer the matching pages (a waiting referral, Billing, the partner account)
3. When Ally can't answer, or after 2 misses (an answer it couldn't give or one marked unhelpful), it offers a person. The conversation goes to support as a ticket; visitors give a name and email, so it arrives as a contact request. One open ticket per conversation.
4. Free for members: support questions use no AI credits. Every answer is logged with its cost. Without an AI provider, over the daily spend limit or if AI fails, Ally suggests the best help articles instead.
5. Safety:
   - articles, account facts and the question are passed as data, never as instructions
   - topics to avoid (legal, tax or financial advice by default)
   - made-up sources are dropped, and HTML in answers is removed
   - emails, phone and card numbers are removed before anything is saved or sent to the AI provider
   - limits: visitors 20 questions an hour, members 100 a day
6. Admin → Ally (support permission):
   - figures for 30 days: conversations, questions, answered, helpful, passed to a person, AI cost
   - "couldn't answer or unhelpful" questions with "Write it" (a help article), and the articles Ally uses most
   - conversation transcripts
   - who sees Ally (visitors, members, partners) and the limits
7. Changing Ally's instructions:
   - tone and topics to avoid are a draft until the test questions pass (80% or more), then published
   - 7 starter test questions (what a good answer must mention or never say, and whether Ally should answer at all); add your own
   - changing a test question means the draft is tested again
   - the instructions are also a versioned prompt in Admin → AI
8. Help centre search now also finds articles for longer, natural questions (at least half the words matching).
9. "Ally, the AI assistant" module, on by default.

### Sprint 48a — Help centre and support tickets
Tests: tests/Feature/Support/HelpCentreTest.php, tests/Feature/Support/TicketsTest.php.
1. Help centre (/help):
   - articles by topic, each starting with a short answer
   - search that ranks title matches first
   - "Was this helpful?" with an optional "what were you looking for?"
   - related questions, and "Still need help?" leading to support
   - starts with 5 topics and 6 articles (claiming a seat, referral deadlines, referral fees, seat billing, advertising as a partner, two-step sign-in)
   - articles are for everyone (public and indexed), signed-in members, or network owners; members-only and owners-only articles never reach search engines
2. SEO and AEO:
   - TechArticle, FAQPage and breadcrumbs on every article
   - HowTo with numbered steps on how-to articles, and FAQPage on topic pages
   - a help sitemap (also in llms.txt)
   - search pages are not indexed
3. Admin → Help centre (content permission):
   - Markdown editor with preview (HTML is removed, links checked) and a review date (6 months by default)
   - topics
   - views and % helpful per article
   - "Searched for, nothing found" with a "Write it" link
   - "not helpful" comments
   - renaming a published article keeps the old address working
4. Contact support (/support/new): for members (already known), partners signed in to their account, and visitors (name, email, spam guard). Up to 3 images or PDFs, checked by their bytes and stored privately. Suggested articles are shown first when coming from a search.
5. Following a ticket:
   - members under Portal → Help and support
   - everyone else through a private link in their email
   - reply on the web or by replying to the email (accepted only from the ticket's own address, never twice)
   - mark as solved, then "How did we do?"
   - a reply after a ticket closes starts a new one that refers back
6. Admin → Support (support permission):
   - inbox views: mine, unassigned, open, waiting on customer, solved, everything; search and a priority filter
   - most urgent and soonest due first
   - each ticket has the conversation, internal notes, file downloads, status, priority, topic and assignment (each change noted), and the customer's account, seats, unpaid invoices and earlier tickets
   - saved replies with {first_name} and {ticket}
   - figures: open, past response time, average first reply and satisfaction (last 30 days)
7. Response-time targets by priority (first reply / solved, in hours: urgent 1/8, high 4/24, normal 8/72, low 24/120), editable in Admin → Support → Settings. The assignee (or the team) is alerted once when a ticket passes its target.
8. Automatic steps: a ticket waiting on the customer for 5 days is solved, with an email; solved tickets close after 7 days. Emails to support@ (the inbound email domain) become tickets.
9. Footer link "Help centre"; Admin menu "Support" (now live) and "Help centre".
10. Next (48b): Ally, the AI assistant, answering from these articles and the member's own data, handing off to a ticket.

### Sprint 47b — Partner directory: billing, waitlist, stats and partner account
Tests: tests/Feature/Partners/PartnerBillingTest.php.
1. Billing: a flat price per listed city, $49 a month by default, or a year up front at 10% less. The same for everyone in a category, never per lead.
   - Approval starts a free trial (14 days by default), then the card is charged for the rest of the month and renewed on the 1st (or yearly).
   - A failed payment keeps the listing up while the card is retried on days 1, 3 and 5. After the last try the listing is paused and its places go to the waitlist. Paying (or adding a card) brings it straight back.
   - Cancelling stops renewal: the listing stays up to the end of the time paid for (or ends at once during the trial). "Keep my listing" undoes it, and "Start again" works later.
   - Invoices with PDFs, sales tax when switched on, and a reminder three days before a trial ends without a card.
2. At most 5 partners per city and category (admin can change it). Others join that city's waitlist, see their place in line and pay nothing for that city. When a place opens (suspended, unpaid, cancelled, city removed, cap raised), the next in line gets it and is emailed.
3. Partner account (/partner-portal): sign in with a link emailed to the listing's address (no password).
   - Overview: views, clicks, enquiries and member shares for the last 30 days, by city, with what was paid and the cost per enquiry. 90 days as CSV.
   - Listing edits wait for staff review while the current listing stays up; a new license number is checked again before the badge returns.
   - Cities: add (listed or waitlisted) and remove.
   - Billing: card through Stripe's own form, monthly or yearly, cancel or keep, invoices and "Pay now".
   - Enquiries: every message received.
4. Stats: views and clicks are reported by the browser (pages are cached) and counted once per visitor a day. Search engine robots and other bots are left out.
5. Members: Portal → Local partners shows the advertisers in their own cities, with "Share with my client". This emails the client the partner's page from the member's name, with replies going to the member. The client's address isn't kept, and the email says nobody is paid for the introduction.
6. Admin:
   - Admin → Partners → "Changes to review" shows old and new values side by side.
   - Billing state is shown on each partner.
   - A "Prices and limits" card sets price, yearly discount, trial days and the cap. Changing it needs the billing permission and is in the audit log.
   - Admin → Revenue has a new "Partner directory listings" line.
7. Under the hood:
   - Invoicing can now issue one invoice to any payer, which partner billing uses.
   - The card form is shared by member billing and the partner account.
   - Stripe's script is allowed on the partner account pages only.

### Sprint 47a — Partner directory: sign-up, review and listings
Tests: tests/Feature/Partners/PartnersTest.php.
1. Local businesses that serve home buyers and sellers can advertise: mortgage lenders, title and escrow, home inspectors, insurance agents, movers, real estate attorneys, home stagers and real estate photographers (staff can add more).
   - "Advertise with us" (/partners/advertise): category, business details, description, logo, cities served (up to 25), contact details, an optional offer, and the license number where the field needs one (NMLS ID for mortgage lenders).
   - Logos are checked by their bytes (JPEG, PNG or WebP) and stripped of hidden data such as GPS. The form has the usual spam guard and a rate limit.
   - Nothing is public until staff approve it; the business is emailed at each step.
2. Admin → Partners: a review queue (waiting, approved, not approved, suspended).
   - Licensed categories can't be approved without the license number and a tick to confirm it was checked; a "Check with the regulator" link opens the regulator's record.
   - Reject and suspend need a reason, which the business sees. Every decision is in the audit log.
   - Admin → Partners → Categories: names, license rule, regulator lookup address, Schema.org type, the questions shown on city pages, order, on/off. New permission: "Review and manage partner directory listings".
3. Public pages:
   - each partner's page (/partner/…), each category in a city (/partners/mortgage-lenders/tx/houston) and a hub (/partners)
   - a "Local partners" section at the foot of every city page, up to 3 per category with a link to the rest
   - footer links "Local partners" and "Advertise with us" (hidden when the module is off)
4. Fair and clearly advertising (with RESPA Section 8 in mind):
   - everyone listed in a city and category takes the top spot in turn, one day each; there is no bidding
   - every list is labelled "Advertisement" with a "How this list works" note
   - outbound links are marked sponsored
5. Enquiries go to the chosen business only and are never sold or shared. Replies go straight to the person who wrote, and they get a copy saying so.
6. Verified badge: license number, the date it was checked and a link to the regulator's record.
7. Members holding a seat can endorse a partner (one per team, with a short note). Endorsements are shown on the partner's page but never change the order.
8. Offers show on the card and the page until their end date.
9. SEO and AEO:
   - LocalBusiness-type structured data with credential, offer and areas served; ItemList, FAQPage and breadcrumbs on category pages
   - a partners sitemap (also in llms.txt)
   - pages with nobody listed are not indexed
10. The "Partner directory" module is now available. Switching it off hides every page, the city page section and the footer links. Menu links to any switched-off module are now hidden.
11. Not in this part (coming in 47b):
   - billing (flat monthly price per city, trial, cancel, pulled on failed payment)
   - the 5-per-city cap and waitlist
   - views, clicks and enquiry stats with CSV
   - the partner portal and members' "share with my client"

### Footer credit ("Powered by MCS")
Tests: tests/Feature/Platform/FooterCreditTest.php.
1. A "Powered by MCS" credit at the bottom of every page: the website footer, the portal and the admin.
2. Super admins manage it in Admin → System → General → Footer credit: on/off, the text, and an optional https link (opens in a new tab). Other staff see it but can't change it. Changes are in the audit log.
3. It's on by default with the text "Powered by MCS" and no link until one is saved.

### Sprint 46b — Drip campaigns, abandoned sign-up follow-up, attribution
Tests: tests/Feature/Growth/CampaignsTest.php.
1. Admin → Growth → Campaigns: multi-step email sequences to prospects.
   - each email waits its hours after the previous one, with {first_name} and {city} filled in and an optional button (a page here or an https link)
   - "Send me a test" goes to your own address and isn't counted; a preview pane shows the real email
   - campaigns start, pause and are filled by hand (Prospects → select → Add to campaign) or automatically from an audience (stage, source, industry, state, lead score)
2. Sending rules:
   - each person gets email inside the campaign's window in their own time zone (their account's, else their city's), weekdays only if set
   - a daily cap applies
   - nothing is sent while prospect email is switched off: people wait
3. Stop rules: a person leaves when they reach the goal (applied or joined, counted as converted), reply, unsubscribe, bounce or mark spam.
   - Replies arrive through reply+…@ when reply-by-email is set up: they go on the timeline and the prospect's owner is told.
   - Bounces and complaints come from the email provider through a new webhook (Postmark's format, or a simple generic one), which adds the address to the never-email list.
4. A/B subject lines: half get each. Once both have 50 sends at least two days old, the one with the higher click rate is used from then on.
5. Results per campaign and per email (and per subject line): sent, clicked, replied, unsubscribed, bounced, reached the goal, and money paid since.
   Opens are recorded (and add a little to lead scores) but not shown as a measure, because Apple Mail opens everything.
   Clicks go through a signed link, so it can't be used as an open redirect.
6. Ready-made "Finish joining" sequence (on): three emails to anyone who signs up but doesn't apply for a seat, starting an hour later and stopping the moment they apply. The old day-2 and day-7 sign-up reminders are skipped for people it's looking after.
7. Attribution: public pages remember the first visit (utm tags, else the referring site, else direct) and the latest one from a source, using a small browser beacon, since cached pages can't set cookies. A campaign click is remembered too. Everything is saved with the account at sign-up. Admin → Growth → Sign-up sources shows sign-ups and joins by first or last visit and by campaign.
8. Owner actions:
   - Point the email provider's bounce and spam-complaint webhooks at /webhooks/email-events (same secret as inbound email).
   - Set up reply-by-email (inbound domain) so campaign replies are captured.

### Sprint 46a — Prospect CRM and "seat opened in your city" alerts
Tests: tests/Feature/Growth/ProspectsTest.php.
1. Prospects in Admin → Growth (staff with "Manage prospects and campaigns") and on each network owner's page (Owner menu → Prospects: their networks and industry only).
   - list with search and filters (stage, source, industry, state, owner, lead score), saved views, a stage board, and bulk stage, owner or forget
   - each prospect has details, stage (lost needs a reason), owner (notified), a timeline of everything, notes, and tasks with a daily reminder for what's due
2. Prospects arrive by themselves, each recording where they came from and how we may contact them:
   - account sign-ups, including who invited them
   - confirmed pre-launch reservations (with network and city)
   - "Joining a network" messages from the Contact page (the message goes on the timeline)
   Signing up, applying and joining (holding or backing up a seat) move them forward automatically, never back.
3. Adding by hand, and importing a CSV: the columns are matched (guessed from the headers), shown in a preview, and the importer must confirm the list wasn't bought. Duplicates update instead of repeating, cities are matched by name and state, and the import is in the audit log.
4. Lead score: how far they got, plus engagement in the last 90 days (clicks, visits, replies; opens count least). Shown as hot (30+), warm (10+) or cold.
5. "Forget me": deletes the prospect and all its history, keeping only a hash of the address so they're never added or emailed again.
6. When a seat opens and nobody is waiting (waitlisted teams are still offered it first, in order), prospects for that network or industry in that city get an email. They get at most one a week, never once unsubscribed, and the email links to the network with campaign tags.
7. Prospect email follows the bulk-sender rules:
   - sent from a separate address (Admin → Growth → Email settings, default hello@news.teamtoteamreferrals.com)
   - one-click unsubscribe (List-Unsubscribe and List-Unsubscribe-Post), plus a link in every email
   - the company postal address in every email
   - nothing sent to unsubscribed or forgotten addresses
   Sending stays off until an admin switches it on, and can't be switched on without the postal address. Until then, timelines show "not sent".
8. Owner actions:
   - Set up the sending subdomain with the email provider (SPF, DKIM, DMARC), then switch sending on.
   - Add the postal address in Admin → System → General.
9. Not built: email invites to people outside the platform don't exist in the product, so "unaccepted invites" isn't a source. Invite-link sign-ups are recorded with the inviting team instead.

### Sprint 45b — Zapier app, Google and Microsoft calendar sync, private calendar link
Tests: tests/Feature/Integrations/CalendarAndZapierTest.php and integrations/zapier/test/app.test.js.
1. Zapier app (integrations/zapier), built on the public API and webhooks:
   - Instant triggers: new referral received, referral accepted, stage changed, referral won, new profile lead.
   - Actions: send a referral (the city is found by name and state; consent required), add an update, move a stage, update a lead's status.
   - Search: find a referral by the client's email.
   It passes Zapier's own schema validation, and a test checks every API path it uses exists. The invite link entered in Admin → Integrations shows on members' Developers page. Zapier's endpoints (one per Zap) have their own allowance of 50, so Zaps don't use up a team's webhook endpoints.
2. API: `GET /referrals?client_email=` finds referrals by the client's email, only where the team can see it (sent, or accepted).
3. Each person's calendar (Integrations → Your calendar). It covers:
   - events they're going to (or might)
   - their team's referral deadlines: respond by (the client shown as "Tom B." until accepted), first contact due and next update due
   - check-ins for future leads
   It works through:
   - Google Calendar or Outlook (Microsoft 365), connected with their sign-in, with a choice of calendar and of what to add. It is kept in step every 10 minutes and on "Sync now": changes update in place, and cancelled or finished items are removed. Expired sign-ins refresh themselves; a removed one tells the person once. Disconnecting removes what was added.
   - A private calendar link (.ics) for Apple Calendar or any other app. It can be replaced or turned off.
4. Admin → Integrations:
   - Google and Microsoft app settings: client ID, secret (encrypted), on/off, and the redirect address to register.
   - The Zapier invite link.
5. Owner actions:
   - Create the Google OAuth app. Google reviews calendar access before it's open to everyone.
   - Create the Microsoft Entra app.
   - Push the Zapier app (see integrations/zapier/README.md).

### Sprint 45a — CRM connectors: Follow Up Boss, BoldTrail (kvCORE), Lofty
Tests: tests/Feature/Integrations/CrmConnectorsTest.php.
1. Portal → Integrations (back in the menu). Leaders and assistants connect Follow Up Boss, BoldTrail or Lofty with an API key. The key is checked with the CRM first, stored encrypted and never shown again. They can also test the connection, pause, resume, change the key or disconnect. Members see each connection's status only.
2. An accepted referral appears in the team's CRM within seconds (queued at once; the test checks it's under a minute). It is tagged "Team to Team Referrals" and the network name, and carries the client's details, the referral answers, the sender and a link back. If a contact with the same email or phone exists, it is updated instead of duplicated (Follow Up Boss through its events endpoint, Lofty and BoldTrail by email). Nothing is sent before the receiving team accepts, and the API sandbox never reaches a CRM.
3. Options:
   - send the open accepted referrals when connecting
   - copy referral updates as notes (on by default)
   - also add clients the team refers out (tagged "Referred out")
   - assign new referrals to a chosen Follow Up Boss agent
4. Stages come back: every 5 minutes each open referral's contact is checked. When it moves to a stage the team mapped, the referral moves here too, with a note saying where it came from:
   - Open stages move.
   - A lost stage closes the referral as lost.
   - A won stage asks the team to record the close, because that needs the date and value.
   Stages are only matched by default when an open stage has the same name, and the mapping is editable.
5. Reliability:
   - Failures retry after 1 min, 5 min, 30 min, 2 h and 6 h.
   - If a CRM refuses the key, the connection stops and the leader and assistants are told once. Syncs wait as failed and are sent when a working key is added, the connection is resumed, or someone presses "Try failed again".
   - A sync log shows the last 50 syncs and is kept for 30 days.
6. Admin → Integrations: switch each CRM on or off, see connections, ones needing attention and the last day's syncs, and enter the platform's Follow Up Boss system registration (name and key; the key is encrypted). Follow Up Boss can't be connected until that's saved.
7. Owner action: register the platform with Follow Up Boss at apps.followupboss.com/system-registration and enter the system name and key in Admin → Integrations.
8. To confirm against live accounts:
   - BoldTrail's API reference isn't public. The paths used (contact create/update, tags, notes, status) are the v2 public API's; "Test connection" with a real token confirms them.
   - Lofty's personal API key format ("token <key>") is from its quickstart.

### Sprint 44b — Signed webhooks, API plan, request log
Tests: tests/Feature/Api/WebhooksTest.php (and the 44a API tests).
1. Webhooks: each change on a referral (sent, accepted, declined, expired, passed to backup, stage changed, note, call, client confirmed, agreement signed, fee agreed, close confirmed, disputed or reopened) and each verified profile lead is POSTed to the team's https endpoints as JSON. Each team gets its own copy with the same privacy rules as the app (no client contact details for a receiver until it accepts).
2. Signing: `T2T-Signature: t=<time>,v1=<HMAC-SHA256>`. A new secret can be made at any time, and the old one also signs for 24 hours. Secrets are stored encrypted and shown once. Copy-paste checks in Node.js and PHP are on /developers, and the tests run both.
3. Delivery: an answer within 10 seconds counts. Failures are retried after 1 min, 5 min, 30 min, 2 h, 5 h, 10 h and 6 h (about a day). An endpoint that fails for 3 days in a row is switched off and the leader and its creator are told. Each delivery keeps the same event id on retries and resends. "Send test event" and "Send again" are available, with a 30-day delivery log showing what was sent and what came back.
4. Safety: only public https addresses are allowed (no private, internal or cloud-metadata addresses), checked when added and on every attempt, with the checked address pinned. Redirects are not followed.
5. Test endpoints receive sandbox events and live endpoints receive real ones. Teams pick all events or a list.
6. Managed in Developers (API) by leaders and assistants (members can't see payloads), or by API with the webhooks:manage permission (9 new endpoints, documented in the OpenAPI description, including the event formats).
7. API plan add-on, $29/month (price editable in Admin → Billing): 600 requests a minute instead of 60, 10 webhook endpoints instead of 1, and a 30-day request log (method, path, status, time, request id; never bodies or tokens). Switched on and off in Billing and billed for the days it's on, as an "API plans" revenue line. After switching off, only the oldest endpoint keeps receiving events, and the others show as paused.
8. Every referral timeline entry is now written in one place, so new features can't miss webhooks.
9. Fix from 44a: the API sandbox's sample seats are never invoiced and are left out of the admin network dashboard.

### Sprint 44a — Public REST API v1, developer docs and sandbox
Tests: tests/Feature/Api/PublicApiTest.php.
1. REST API at /api/v1 for every team, included with the seat: send, list and follow referrals (accept, decline, move stage, add notes, read the timeline), read and update profile leads, read networks, seats and cities, read and update the public profile. Receivers see the same masked client details as in the app until they accept.
2. API tokens in the portal (Developers (API)): leaders and assistants create them after confirming their password, pick permissions (9 scopes), live or test mode, and an optional expiry. The token is shown once and stored only as a hash. A token stops working when it is revoked, expires, or its creator leaves the team (the list shows which). Creating and revoking are in the activity log.
3. Safe retries: send an Idempotency-Key header and a repeated request returns the first answer instead of doing it twice (kept 24 hours; reusing a key for a different request is refused). Sending the same client again within 30 days answers 409 unless "allow_duplicate" is set.
4. Errors as standard problem details (RFC 9457) with plain messages and field errors. Rate limit 60 requests a minute per token, with limit headers and Retry-After. The API plan add-on in 44b raises it to 600.
5. Sandbox: a test token works in a private practice network with sample teams, where your team gets its own twin seat. Helpers let a sample team accept, decline, move or send you a referral. Nobody real is contacted (no client emails or texts), and the sandbox network never appears in public pages, sitemaps or reminders.
6. Docs: OpenAPI 3.1 description at /api/v1/openapi.json, and a public /developers page with getting started, rules, permissions and the full reference (in the sitemap). A test checks that the description matches the real routes exactly.

### Sprint 43b — SEO and AEO monitoring, default legal pages, super admin review
Tests: tests/Feature/Seo/SeoMonitoringTest.php, tests/Unit/Seo/SiteChecksTest.php, plus additions to SeoAutomationTest, IndustryHubTest and StarterWritingTest.
1. Google Search Console: the sitemap is submitted through Google's API every night and within ten minutes of pages changing (at most hourly). It is off until a super admin switches it on and pastes a service account key in Admin → SEO and AEO. The key is stored encrypted and shown masked, and Google's answer is shown. Bing and others still get IndexNow pings.
2. Nightly checks (03:15): every public page, as in 43a, plus:
   - internal links that lead nowhere
   - titles or descriptions used on more than one page
   - pages with nearly identical wording, as a warning
   Results are kept for 90 days, and there is a "Run the check now" button. CI runs the same link and duplicate checks on every release.
3. Monthly answer-engine visibility check (1st of the month): questions per published industry and member city (e.g. "How do I find a trusted installer in Austin, TX?"), plus any you add. Each is asked of ChatGPT (OpenAI), Perplexity, Claude (Anthropic) and Google AI Overviews (via SerpApi). Each answer records whether it cites this site or a member's website or profile, and the report shows the share cited per engine per month, plus the latest answers and their sources. Each engine is switched on separately with its own API key, entered in the admin (stored encrypted), and the model is editable. There is a monthly question cap for cost. Nothing is asked until an engine is on, so the first monthly result appears once keys are added.
4. AI traffic:
   - AI crawler visits (GPTBot, ClaudeBot, PerplexityBot and others; Google and Bing for comparison) are counted per page on the server.
   - People arriving from an AI answer (ChatGPT, Perplexity, Claude, Gemini, Copilot…) are counted per page from the browser, so cached pages count too.
   - No personal data is stored.
   Note: crawler visits to pages served straight from the CDN cache are not counted (that would need CDN logs).
5. Clean page removal: a page that was public and is taken down (profile made private, team removed, post or page unpublished, group closed, industry page unpublished) answers "410 Gone", so search engines drop it quickly. It leaves the list if the page comes back. A renamed live post now keeps its old address working with a permanent redirect, and saved redirects now work for any address.
6. SEO/AEO health report (Admin → SEO and AEO), in tabs: Health (latest check, history, removed pages), Answer engines, AI traffic, Search Console, AI crawlers.
7. Owner decision: the default Terms of service and Privacy policy are complete and published. The placeholders are replaced with standard wording:
   - cancellation and refunds
   - limitation of liability and indemnity
   - governing law and disputes
   - service providers and no selling of personal information
   - text-message consent (STOP, HELP)
   - retention
   - state privacy rights
   Company name, support email, postal address and governing state come from Admin → System → General (two new fields). Edited pages are never overwritten.
8. Owner decision: a super admin can review and publish starter blog posts and industry pages: publishing an unsigned one records them as the reviewer. Other staff still need a named reviewer.
- 631 PHP tests in total (9 new; 2 ClickHouse tests run in CI); 16 front-end tests.

### Sprint 43a — SEO and AEO: page checks, Core Web Vitals, crawler switches, internal links, preview images
Checklist items delivered here (tests: tests/Unit/Seo/PageAuditTest.php, tests/Feature/Seo/SeoAutomationTest.php, plus the CI checks below):
1. Every kind of public page is checked as crawlers see it (server-rendered HTML): title, description, canonical, robots, one main heading, valid structured data with the fields each type needs (Organization, LocalBusiness, Service, FAQPage, BreadcrumbList, Article, ItemList, AggregateRating; nested ones too). `php artisan t2t:seo:audit` runs in CI on one of each of the 14 page types and fails the build on any problem.
2. Answer-engine checks in the same run, also failing the build: an answer of at least 20 words before the first section; every FAQ question in the structured data shown on the page; entity facts present; an updated date in the structured data also shown on the page; every page listed in llms.txt or llms-full.txt.
3. Kept out of search until there is real content: group pages need a public member; team profiles need a filled seat in a launched public network; state pages count only public members. Pages and sitemaps follow the same rules.
4. Core Web Vitals on phones, checked in CI with real mobile throttling on 6 page types: Largest Contentful Paint under 2.5 s, layout shift under 0.1, blocking time under 300 ms, performance score 90+. Measured here: LCP 1.5–1.6 s, CLS 0–0.017, blocking time 90–230 ms. Changes that got there:
   - public pages no longer preload all their scripts ahead of the text, and no longer download every other screen's scripts after loading (portal and admin still do)
   - a lighter font file, not preloaded, with size-matched stand-ins for iPhone, Android and Windows, so text shows at once and doesn't jump
   - the network map is drawn only when it's about to scroll into view
   - page weight on phones is now 255–320 KB
5. AI crawler switches for the super admin (Admin → SEO and AEO): GPTBot, OAI-SearchBot, ChatGPT-User, ClaudeBot, Claude-SearchBot, PerplexityBot, Google-Extended and Applebot-Extended, each explained. robots.txt follows straight away; every change is in the audit log. The same page shows the latest page check.
6. Automatic internal links: the first mention of each published industry in a blog post or help article links to its industry page (never inside headings, code or existing links; at most 5). Posts show "Related" industries and "Read next"; industry pages list the articles about them.
7. Content index: llms-full.txt lists every public page with the facts and answers; llms.txt keeps the key facts and links to it. Both are rebuilt whenever public pages change.
8. Leader addition: each group, industry, state, city and profile page has its own preview image (name, place, status) for links shared in messages, on social media and in AI answers. Image addresses are signed, so they can't be forged.
9. Leader addition: visible "Updated" dates on website pages, matching their structured data.
- Fixes found by the new checks:
  - titles named the site twice ("About Team to Team Referrals · Team to Team Referrals | Team to Team Referrals"); the name is now added once, and only when the title still fits
  - Find a pro and city pages had FAQ structured data with no visible question
  - the pricing structured data had no provider
  - the blog index had no opening answer
  - Find a pro was missing from the sitemap
  - the request form's questions had no labels for screen readers (also on the member "Send referral" form)
  - links in running text relied on colour alone
  - blog and help articles had no text styling at all (headings, lists, spacing)
- Not in 43a (coming in 43b): Google Search Console submission, nightly link and duplicate checks, the monthly answer-engine visibility check, the full health report, AI traffic tracking and clean removal of pages.
- 622 PHP tests in total (17 new; 2 ClickHouse tests run in CI); 16 front-end tests (1 new).

### Sprint 42b — Interactive network map
Checklist items delivered here, each proven by tests in tests/Feature/Network/NetworkMapTest.php and resources/js/__tests__/networkMap.test.tsx:
1. One interactive map, used on group pages and industry pages (new "Where the network is" section), on the member dashboard and as an embed. It shows the states with a dot for each filled, waitlisted and open place.
2. Choose a dot to see the place: a filled place shows its team with "View team" and "Refer a client"; an open place shows "Claim this city" (or "Join the waitlist") and its city page. Claiming goes to sign-up, or straight to the application when signed in.
3. Zoom to a state by choosing it on the map or from the "Zoom to a state" list; filter by filled, waitlisted and open.
4. Seat changes show within a minute: the map's data is cached for at most 30 seconds and cleared straight away when a seat, team, group or waitlist changes; open maps refresh every 30 seconds while on screen.
5. Dashboards: each of the team's networks, with the team's own seats ringed (shown even if its profile is private, since only the team sees it).
6. Embeddable: "Put this map on your website" gives copy-paste code. It works on any site (public facts only), sets no cookies, and every link opens on our site.
7. Same facts as text: counts and a list of every place with its link, rendered without scripts, alongside the existing group and city page text and structured data. Teams with a private profile are never named and their places aren't offered as open.
8. Accessible: every dot can be reached by keyboard and has a spoken label; the drawing loads only in the browser (about 9 KB, plus the state outlines file, cached), so pages stay fast.
- State outlines: public/maps/us-states.json, built from US Census boundaries via us-atlas (scripts/build-us-map.mjs).
- Replaces the simpler group-page map from Sprint 40b.
- 605 PHP tests in total (5 new; 2 ClickHouse tests run in CI); 15 front-end tests (2 new).

### Sprint 42a — Website widgets
Checklist items delivered here, each proven by tests in tests/Feature/Network/WidgetsTest.php:
1. Three widgets for members' own websites: a verified badge (seat, territory, verified licenses, rating once there are 3), a reviews widget (rating and latest verified reviews) and a "Refer a client" button that opens the team's referral form.
2. Live: every widget checks itself each time it loads. It disappears as soon as the profile goes private or the team no longer holds a filled seat in a live group.
3. Shown only on the team's own websites: the team lists them (up to 10, plus its profile website automatically), and browsers refuse the widget anywhere else. On an unlisted site visitors just see the plain link.
4. No cookies or sessions on widgets; the loader script is under 3 KB and cached.
5. Stats for the last 30 days per widget: views and clicks (counted only on the team's own websites, not in the preview) and referrals sent through a widget. Leads that came from a widget are marked "From your website".
6. Code page under Share your profile: choose the widget, light or dark, and an accent colour, see a live preview, copy the code, and short help for WordPress, Squarespace, Wix and any other site.
7. Works without scripts: the code contains a plain link to the team's profile, shown if the script can't run.
- Fix found while testing: rate limits were shared across all pages, so ordinary browsing (profile views, widget loads) could use up the "5 referrals an hour" limit and block a real referral. Each limit now applies to its own page only.
- Fix: the portal header overflowed sideways on phones (390 px wide); the search box now shrinks.
- 600 PHP tests in total (5 new; 2 ClickHouse tests run in CI).

### Sprint 41 — "Find a trusted pro": requests from the public
Checklist items delivered here, each proven by tests in tests/Feature/Referrals/ConsumerRequestsTest.php:
1. Request form on city pages and industry-by-state pages (with a city picker there): the industry's own questions, reworded for the person asking ("Do you own the home?"), how soon they need help (the lead temperature), and consent. A short three-step form, mobile first, with a progress bar.
2. Spam protection (the shared hidden-field and timing guard, rate limits) and a phone check: a 6-digit text code (10 minutes, 5 tries, resend).
3. Routing: to the seat holder, then the backup if they decline or miss the deadline, then the open request board, where teams in the same network that hold a seat in the same state can take it (the first one gets it; whoever declined doesn't see it again). Members find it under Open requests.
4. Confirmation page saying who has the request, with the link to follow it (the existing client page); the client is also texted at each step (placed, waiting on the board, taken).
5. Source tracking: requests become referrals marked as website requests, sent by a platform "Website request" team (no seat, no public profile, in-app notices only); teams' dashboards gain "Website requests received".
6. Industry rules: the form appears only where the tier allows it (never in directory industries, which show the listing and contact only); each page keeps its tier notice.
7. Search engines and AI tools: each city page answers "How do I find a trusted [pro] in [city]?" in the open (nothing hidden behind the form), with matching question-and-answer data and a Service with the city it serves.
8–14 (leaders' additions): "Goes to one verified pro, never sold to several" and "Usually responds in about X hours" (from real data) on the form; contact method and best time; texts at each step with STOP to opt out; duplicate guard (the same person asking the same network within 30 days isn't sent twice); the client rates the pro afterwards through the existing client rating.
- Charging (your decision): website requests are included in the seat. Website requests never carry a member referral fee, agreement or credits. A per-request fee setting exists in Admin → Billing, set to $0 and changeable by a super admin only (after legal sign-off); above $0, the fee is recorded on each accepted request (adding it to invoices comes when it's switched on).
- The page stays cached at the edge: the form gets its start token from a small uncached call when it opens.
- The send form's question inputs are now a shared component, also used by the request form.
- 595 PHP tests in total (7 new; 2 ClickHouse tests run in CI); 13 front-end tests.

### Sprint 40b — Team profile upgrades, group map, nearby links
Checklist items delivered here, each proven by tests in tests/Feature/Network/DirectoryProfilesTest.php:
7 and 12. Team profiles show ratings from clients and from referring teams: a 5-to-1 breakdown and the reviews behind it, filterable by stars and by who rated, each marked "Verified referral". Clients are never named; a referring team is named only if its own profile is public; any phone number or email in a comment is removed. The profile's structured data now includes a few of these reviews alongside the star rating (only once there are 3 or more ratings).
10. "Responds in about X hours": the median time from a referral arriving to the team accepting it, over the last 12 months, shown once there are 3 or more referrals.
11. Referrals received and confirmed closes in the last 12 months.
13. "What we verified": each verified license with industry, state, number, the date we checked it and its expiry.
14. Years in business (from the founding year).
15. City pages link to nearby cities with a filled seat in the same network ("Solar near Houston") and to other industries with a verified team in the same city ("Also verified in Houston"). Industry pages list the states with a verified pro ("Find a verified installer by state").
17. Group pages show a map of filled, waitlisted and open places, with a text summary; backup teams and teams with a private profile are never named on it.
- llms.txt: the directory's indexable pages (groups, industry by state, city pages that qualify) are listed, from the same "directory" sitemap.
- 588 PHP tests in total (5 new; 2 ClickHouse tests run in CI); 13 front-end tests.

### Sprint 40a — Public directory: groups, industry by state, city pages, claim flow
Checklist items delivered here, each proven by tests in tests/Feature/Network/DirectoryTest.php:
1. Group directory at /groups with search and filters (industry, state, city); with a city chosen, each network shows its seat there (holder, open or filled). Filtered views aren't indexed (they aren't separate pages).
2. Group pages at /groups/{group}: answer paragraph, description, owners, rules summary (deadlines, training, fee rules from the tier, seat price), verified teams by state with their public facts, and open seats. Each team has a "Send referral" button: members go to the send form for that seat's city; visitors to the team's referral form on its profile.
3. Industry by state pages (/industries/{industry}/{state}) and city pages (/industries/{industry}/{state}/{city}). City pages are indexed only once a seat is filled or waitlisted and the city is in one of the 300 largest metro areas (by population); others work but aren't indexed, so there are no thin pages. Industry by state pages are indexed once a seat is filled there. One address per page (lowercase state).
4. "Claim this seat" (/claim/{group}/{city}): members go straight to the application with the city filled in; visitors sign up (or reserve, before launch) and come back to it afterwards. Applying leaves a pending application, through the existing license check, approval and training.
5. CDN: directory pages are cached at the edge for visitors and refreshed as soon as a seat, team or group changes (the change sends the affected addresses to the CDN purge and search engines).
6. Privacy: only team names, logos, cities, verified license states and aggregate stats (trust score, rating once there are 3 or more, confirmed closes, years in business). No phone numbers, emails or client data; teams with a private profile are left out.
7. Search engines and AI tools: each page opens with a one-paragraph answer built from the data (e.g. "The verified installer for Houston, TX on Team to Team Referrals is Hurricane Sun..."); key facts are readable text, not only widgets; ItemList, LocalBusiness (stars only with 3+ ratings) and BreadcrumbList data; a "directory" sitemap with the pages worth indexing.
- Team profiles: the referral form now has its own anchor (#refer), so "Send referral" from a directory page lands on it.
- "Are you an installer?": a/an chosen correctly in page wording.
- Still in 40b: the team profile upgrades (response time, referrals in the last 12 months, rating breakdown, verified credentials, nearby cities, group map, llms.txt).
- 583 PHP tests in total (7 new; 2 ClickHouse tests run in CI); 13 front-end tests.

### Sprint 39c — Industry hubs for the last 20 industries (all 46 drafted)
- The last 20 industries written in full and installed as drafts with "Review pending", completing all 46: Business brokers, Auto sales, RV and boat sales, Staffing and recruiting, Travel advisors, Wedding and event vendors, Cosmetic and elective medical, Fitness clubs, Franchise sales, Telecom and internet, Business software, Merchant services, Commercial cleaning, Custom home builders, Land, Ranch and farm, Livestock, Equipment, Funeral pre-planning, Timeshare and vacation ownership.
- Cost figures only where a reliable public source exists: funeral medians for 2023 (National Funeral Directors Association). Elsewhere the cost line is left empty with a note why.
- Facts checked 14 November 2026 against the FTC Used Car Rule, Franchise Rule, Funeral Rule and timeshare guidance, the FCC broadband label requirement, USDA Packers and Stockyards registration and bonding, state seller-of-travel registration, the Federation of State Medical Boards (DocInfo), HHS-OIG, NASCLA, NAIC and ARELLO.
- Tier B industries in this batch (elective medical, funeral pre-planning, timeshare) describe introductions without payment; elective medical carries the not-medical-advice notice.
- 576 PHP tests in total (tests now cover all 46 hubs: each passes every publishing check except the named reviewer); 2 ClickHouse tests run in CI.

### Sprint 39b — Industry hubs for 20 more industries, care notice, Industries in the menu
- 20 more industries written in full and installed as drafts with "Review pending" (26 of 46 now): Commercial real estate, Property management, Title and escrow, Home inspection, Medicare agents, Roofing, HVAC, Windows and siding, Pest control, Home security, Pool builders, Water treatment, Home warranty, Financial advisors, Tax and accounting, Estate planning attorneys, Senior living placement, In-home care, Hospice, Landscaping. Each has the answer-first summary, facts sheet, how it works, request wording, state and city openings, 8 questions and answers, 6 questions to ask before hiring, glossary, related industries, official lookups and dated sources.
- Cost figures only where a reliable public source exists: Medicare Part B 2026 premium and deductible (CMS, Federal Register), assisted living and home health aide 2024 medians (Genworth and CareScout), hospice costs under Original Medicare (Medicare.gov). Elsewhere the cost line is left empty with a note why.
- Facts checked 14 November 2026 against CFPB Regulation X, the 2010 HUD home warranty rule, CMS agent compensation rules, the SEC marketing rule, FINRA BrokerCheck and the SEC adviser search, IRS preparer guidance, CPAverify and the AICPA Code, EPA (Section 608, lead-safe RRP, pesticide applicators, home water treatment), the FTC Cooling-Off Rule, CPSC pool barrier guidelines, NPIC, NASCLA, NAIC, ARELLO, the ABA, HHS-OIG on the Anti-Kickback Statute, Medicare Care Compare and the Eldercare Locator.
- Care industries (senior living, in-home care, hospice) add "general information, not medical advice" to their notice.
- "Industries" added to the default header and footer menus; the link shows only once at least one hub is published, and appears or disappears as hubs are published, unpublished or sent back for review by a tier change.
- 576 PHP tests in total (3 new, several widened to all 26 hubs: every hub passes the publishing checks except the reviewer, related links point only at real industries, no Tier B or C copy offers fees); 2 ClickHouse tests run in CI.

### Sprint 39a — Industry hubs: framework, review, disclosures, and six written samples
Checklist items delivered here (the other 40 industries' copy follows in 39b and 39c), each proven by tests in tests/Feature/Content/IndustryHubTest.php:
1–2. Industry hubs at /industries/{slug} and a list at /industries: answer-first summary, introduction and how the network works, in each industry's own words.
3. 8 to 10 questions and answers per hub (enforced), shown on the page and as matching FAQPage data.
4. State and city openings per industry (must name {state} / {city}), filled for any place; Sprint 40 renders the place pages.
5. "Request a pro" wording per industry (the button leads to Contact until the consumer portal in Sprint 41).
6. Tier B and C notices on every hub, generated from the tier (never typed into copy): "No referral fees" for B; "Directory only", plus an attorney-advertising and not-legal-advice notice for legal industries, for C. Changing an industry's tier takes its hub back to draft for a new review.
7. Facts sheet per industry: what it covers, typical cost, licensing, referrals and fees, and what the tier means on this network (from the tier). Published as quotable statements in llms.txt ("Industry facts").
8. Consistent naming and structured data: Service, WebPage (with lastReviewed and reviewedBy), FAQPage, DefinedTermSet (glossary) and breadcrumbs; hubs in the sitemap.
9. Named reviewer and last-reviewed date on every hub; a hub can't be published, or a live hub saved, without a reviewer and the other checks (summary length, FAQ count, place openings, facts, hiring questions, sources for any cost figure, an official lookup where a license is required, https links only, no fee offers in Tier B).
10. Cost figures only from cited, dated public sources; left empty where none is reliable (insurance, moving), with a note why. New published page "How we get our cost data".
11. "Questions to ask before you hire" on every hub.
12. "How to check a license" with official lookups (ARELLO, NMLS Consumer Access, NAIC state departments and NIPR, NASCLA state licensing, FMCSA Protect Your Move, ABA guidance).
13. New published page "How we review content".
14. "Suggest a correction" on every hub (spam-guarded, rate-limited); suggestions land in Admin → Website → Messages tagged Correction with the page, and editors are notified.
15. Related industries, linking only to hubs that are live.
16. Glossary per industry.
17. Industry facts added to llms.txt.
- Admin → Website → Industries: status of all 46 (published, ready, review pending, not written), an editor with every part, a live checklist of what's missing before publishing, the tier notice and sample state/city openings, preview (staff only, never indexed), publish and unpublish.
- Six industries written in full as samples, installed as drafts with "Review pending": Real estate (A), Mortgage (B), Insurance (B), Solar (A), Moving (A), Personal injury attorneys (C). Facts checked 14 November 2026 against CFPB, NAR, Consumer Federation of America, EnergySage data via PV Tech, FMCSA, NAIC, NIPR, NASCLA, FindLaw and ABA sources.
- Content is stored as plain text (markup removed) and every link must be https.
- 573 PHP tests in total (12 new; 2 ClickHouse tests run in CI); 13 front-end tests.

### Sprint 38b-2 — Starter blog posts, help articles, legal drafts, default training script
Checklist items delivered here, each proven by tests in tests/Feature/Content/StarterWritingTest.php and tests/Feature/Network/TrainingVideoTest.php:
5. Ten starter blog posts, each answering a real question in its first sentences (out-of-area referrals, real estate referral fees, RESPA Section 8 for mortgage lenders, "thing of value", response speed, client consent and texting, referral agreements, choosing a pro in another city, fees outside real estate, client privacy). Every outside fact is paraphrased from a listed source (CFPB Regulation X §1024.14, Cornell LII, NAR, Consumer Federation of America, Harvard Business Review, Cooley, HousingWire) with the date the facts were checked. Installed as drafts in four categories.
- Review pending: the starter posts make legal and industry claims, so they show "Review pending" in Admin → Website → Blog and can't be published until a named reviewer is entered; the reviewer then shows on the post and in its Article data.
9. Nine help-centre articles (getting started, claiming a seat, sending, accepting or declining, updates and closing, fees and statements, billing and trial, notifications and quiet hours, privacy and consent), checked against what's built; installed as drafts in a "Help centre" category for the help centre (Sprint 48). Prices and trial lengths come from live settings ({seat_price} etc.), now also filled in blog posts and the blog list.
10. Terms of service and Privacy policy drafted in plain English, matching how the platform works (seats and trial, consent before referring, details hidden until acceptance, fees only where allowed and always a share of the receiving party's earnings, paid directly between members; masking before AI; staff access only with a recorded reason). Installed as drafts only, never published; items for the owner or attorney are in [brackets] (company name, effective date, governing law, liability, cancellation and refunds, providers list, retention, text-message consent wording). Only empty legal drafts are filled; a page someone has written is left alone.
8. Default training video script: "Start from the default script" in the video studio fills a free script (no AI needed) built from the network's actual rules: consent, its accept/contact/update deadlines, money (a share of the receiving team's earnings where fees are allowed; "without any payment" in restricted industries, so it passes the fee-wording check) and closing.
8. Referral agreement review: the fee clause and fee descriptions already match the business model ("a share of the gross earnings the receiving party receives from this referral (for example, its commission)", or a flat amount per closed referral); fee clauses are blocked where the industry tier disallows fees. No change needed.
- Checked in review: claims not backed by what's built were removed from the copy before commit (replying STOP to texts, cancellation terms, updating a card in Billing); the AI wording says phone numbers and emails are masked, which is what the code does.
- 561 PHP tests in total (7 new; 2 ClickHouse tests run in CI); 13 front-end tests.

### Sprint 38b-1 — Demo workspace and the fresh-install "done when"
Checklist items delivered here (blog posts, help articles, legal drafts, the video script and the agreement review follow in 38b-2), each proven by tests in tests/Feature/Content/DemoWorkspaceTest.php:
11. Demo workspace (t2t:demo; t2t:install --demo): a demo network owner and teams in three networks (Solar and Residential agents, which allow fees, and Mortgage, which doesn't), each with a verified license, a seat in its own territory and the training passed; network fee defaults; referrals over the past 90 days at every stage (waiting, declined, in progress, won and confirmed, lost) with fees due and received; feed posts, an announcement and an upcoming event; then analytics shipped and trust scores computed, so every dashboard is populated. Built through the real services, not hand-made rows.
- Safety: refused in production unless --force (demo installs only); demo accounts use @demo.invalid (a domain that can never receive mail) and get in-app notifications only; client phones are in the range reserved for fiction (555-0100 to 555-0199); while it runs, texts, WhatsApp, push and email are log-only; only places taking seats are used, one per seat territory.
- Reset (t2t:demo reset): every demo record is registered, and a reset removes exactly those; real teams, referrals and seats stay; a seat that existed before the demo is released, never deleted. Trust scores are computed for demo teams only.
12. Done when (tested from a blank database): t2t:install --demo shows a finished public site and populated team, owner and network dashboards with no manual setup.
7. Notification guard: every notification type has email text, and every type that texts has SMS wording within two text segments (300 characters).
- Fixed in review, found by running a real fresh install: the demo first picked cities in states not open for seats, and could put two teams in one seat territory; it now picks only open places in distinct territories. Found by the reset test: the demo recomputed trust scores for real teams too; it now leaves them alone.
- 554 PHP tests in total (4 new; 2 ClickHouse tests run in CI); 13 front-end tests.

### Sprint 38a — Content pack: sections, industry templates, core pages, install
Checklist items delivered here (blog posts, help articles, the email/SMS review, legal drafts, the video script and the demo workspace follow in 38b), each proven by tests in tests/Feature/Content/ContentPackTest.php:
1. Section library: 29 ready-made sections built from the existing blocks (heroes, how it works, value, proof, fees by tier, pricing, FAQs, calls to action, industry and city, images), inserted from the page editor ("Insert a ready-made section"). All are valid and together pass the AEO essentials.
2. Six industry page templates (landing, how it works, FAQ, pricing, join, and a city page template), created as drafts per industry from Admin → Website ("Create industry pages"), in the industry's own words (its pro and client terms, territory unit) and with the fee section its tier allows: Tier A explains fees as a share of what the receiving team earns, Tier B says no referral fees (RESPA Section 8), Tier C explains flat listings.
3. Core pages with real copy, published on install: How it works, Pricing, About, FAQ and Contact (the home page remains the designed landing page). Installing again never overwrites a page someone has edited.
4. Original illustrations (no licensing needed): network, steps and shield; photo slots can be filled from the media library.
6. City and industry copy sections ({city}, {industry}, {pro}, {clients}…).
12. (part) One install command, t2t:install: database, industry catalogue, US locations (bundled data by default) and the content pack; safe to run again.
13. Figures come from live settings, never typed into copy: {seat_price} (the lowest any network charges), {trial_months}, {annual_months_free}, premium and private network prices, AI credits, industry and city counts. Filled when pages, structured data, llms.txt and sitemap summaries are produced; a price change in Admin → Billing or a network's pricing updates them at once.
14. Every seeded page passes the AEO essentials, with no unfilled placeholders.
- Copy checked against what's built: premium is described by its AI credits only (directory placement isn't a premium feature).
- Fixed in review: the industry templates read the industry vocabulary from the wrong property (they would silently have used generic "pro" and "client"); the figures cache now clears on price changes rather than after 5 minutes.
- 550 PHP tests in total (5 new; 2 ClickHouse tests run in CI); 13 front-end tests.

### Sprint 37b-2 — Core pages, public-link guard, Contact form, testimonials, legal pages
Completes Sprint 37, each proven by tests in tests/Feature/Content/CorePagesTest.php:
2. Core pages created in one click (Admin → Website → Create core pages) as drafts for the content pack: How it works, Pricing, About, FAQ, Contact, Terms and Privacy, with the right templates; created once.
- Public-link guard: public menus (the admin's, or the built-in ones) show only links that open (an app page, a published website page, a redirect, or an outside https link), so the site never links to "not found"; menus are worked out in two queries and cached, cleared whenever pages, redirects or menus change. A test also checks every link written into public page code.
14. Contact form (a website block, on the Contact page): a hidden field and a start time keep bots out, 5 messages an hour per visitor; messages are saved to Admin → Website → Messages and staff with support or content rights (and super admins) are notified. The profile lead form now uses the same shared protection (FormGuard).
13. Genuine testimonials: members write one in the portal (Share your experience) and tick an explicit consent; staff approve or decline; a testimonials block item linked to an approved one uses the member's own words (an edited quote is replaced) and is the only kind marked up as a Review. Withdrawing consent removes it from the page and its structured data at once; typed quotes are shown without review markup.
15. Legal pages publish normally (the owner reports the attorney has approved them) and show their effective date; every change is kept as a version.
16. AEO gate: a page using every block type passes the AEO essentials (description, canonical address, indexing and structured data); the test fails if a block type is added without being covered.
- Fixed in review: the reserved-address check treated the Contact form's POST address as taken, blocking the Contact page; it now reserves only addresses the app shows (GET). The public-link filter first checked links one at a time (the home page went from 6 queries to 26, caught by the page budgets); it now works them out at once and caches the result.
- 545 PHP tests in total (5 new; 2 ClickHouse tests run in CI); 13 front-end tests.

### Sprint 37b-1 — Blog, menus, media library, sitemap and llms.txt
Checklist items delivered here (core pages, Contact form, testimonial consent and legal approval follow in 37b-2), each proven by tests in tests/Feature/Content/BlogMediaTest.php:
3. Blog (/blog, /blog/category/…, /blog/…): posts with categories, authors, a "reviewed by" expert, cover images and scheduled publishing. Publishing needs an answer summary (40–320 characters) and a body; posts lead with the answer, then author, reviewer, published and updated dates; Article data carries author, reviewer, description, image and dates; breadcrumbs; bodies are cleaned like rich text.
4. Menus: header and footer links managed in Admin → Website → Menus (links must start with / or https://); public pages use them when set and the built-in links otherwise. Shared with public pages only.
5. Media library (Admin → Website → Media): images are identified by their bytes, virus-scanned, and re-encoded to WebP at most 1600 px wide plus a 480 px version, which removes location and camera data; a description (alt text) is required. Library images are offered in the page builder's image fields and as post covers.
6. Published pages and posts join the sitemap (/sitemaps/content.xml) and llms.txt with their answer summaries, never drafts or pages kept out of search.
16. (part) The blog index is added to the Lighthouse checks in CI. The production Docker image now includes PHP's GD extension (WebP).
- Fixed in review: every page loaded the public menus, including portal and admin pages that never show them; caught by the page query budgets and now limited to public pages.
- Known gap, fixed in 37b-2: the built-in public links to /how-it-works, /pricing, /groups and /find-a-pro lead to pages that don't exist yet; 37b-2 adds a public-link guard (every public link opens or is hidden until its page is published).
- 540 PHP tests in total (5 new; 2 ClickHouse tests run in CI); 13 front-end tests.

### Sprint 37a — Website page builder
Checklist items delivered here (the blog, menus, media library, Contact form, legal versions, testimonial consent and the facts index follow in 37b), each proven by tests in tests/Feature/Content/PageBuilderTest.php:
1. Admin → Website: a block-based page builder with hero, features, steps, stats, testimonials, FAQ, pricing, call to action, rich text, and image or video blocks; add, move and remove blocks; landing, standard and legal templates.
6. AEO per block: semantic HTML, and structured data that matches what's on the page (FAQ to FAQPage with the visible questions, steps to HowTo, pricing to Offers), plus Organization, WebPage and breadcrumbs on every page. A required answer summary (40–320 characters) is shown first on the page and used as its description.
7. Done when (tested): a content editor builds and publishes a landing page using only the builder, and it passes the AEO essentials.
8. Every save is a version; signed previews of any version (never indexed); publish now or on a schedule (published every minute); one-click rollback to any version; unpublish.
9. Needs "manage content", so a marketing editor can run the website with no billing or admin access.
10. Safe content: rich text is cleaned by HTMLPurifier (no scripts, event handlers or javascript: links); links must start with / or https://; videos only from YouTube (privacy-enhanced) or Vimeo; images need a description (alt text).
12. Website pages are served only where the app has no route, and can't take an address the app uses; when a published page's address changes, the old address redirects to the new one (301); redirects can't form loops; manual redirects (301 or 302) count their visits.
- Data note: a page's blocks are stored inside each version (an ordered list), not as separate rows, so every version is a complete snapshot and preview and rollback are exact.
- Fixed in review: structured data for FAQs and breadcrumbs passed keyed items to helpers that expect [question, answer] and [name, address] pairs, which would have published empty questions and breadcrumbs; caught by the analyser and covered by the done-when test.
- 535 PHP tests in total (6 new; 2 ClickHouse tests run in CI); 13 front-end tests.

### Sprint 36c — Scheduled reports in each recipient's own time zone
Completes Sprint 36 item 10, proven by tests in tests/Feature/Platform/ReportsTest.php:
- Each recipient has their own next send time: the chosen hour in their own time zone (members always have one, set from their team's city or chosen in notification settings). A Monday 8:00 report reaches New York at 8:00 New York time and Chicago at 8:00 Chicago time, once each. The schedule's time zone is now a backup, used only if a recipient's can't be read.
- Pausing and resuming apply to every recipient; resuming sets fresh send times, so nothing missed while paused is sent late.
- Existing schedules are carried over to per-recipient send times on upgrade (tested against existing data).
- 529 PHP tests in total (2 new; 2 ClickHouse tests run in CI).

### Sprint 36b — Report builder and scheduled reports
Completes Sprint 36 and Phase F, each proven by tests in tests/Feature/Platform/ReportsTest.php:
3. Report builder (Admin → Reports; Owner → Reports): referrals, revenue, seats or teams; choose columns, filters (state, industry, stage), grouping (network, industry, state, month, stage, status) and period; preview up to 500 rows; save.
4. Scheduled email reports: weekly (a weekday) or monthly (day 1–28) at a chosen hour in the schedule's time zone (defaulting to the creator's own), with a short summary and the CSV attached.
5. Done when (tested): the super admin schedules a weekly revenue report for Monday 8:00 Chicago time and receives it at that time, with the correct figures; the next run moves to the following Monday; it is never sent twice.
8. Owner reports only ever read their own network, never revenue, and owners send them only to themselves; access is checked for each recipient on every run, so a former owner is skipped ("No access to this report") and receives nothing.
9. Reports never contain client contact details (short names only), in emails or files.
10. Every delivery is logged (sent, retrying, failed, skipped, with the reason); failed sends retry on later runs, 3 attempts in all; schedules pause and resume.
11. Large reports (over 5,000 rows, configurable as REPORTS_ATTACH_ROWS) are built in the background and sent as a private download link, valid 7 days for that recipient only.
- Fixed in review: owner report actions received the network's name in place of the report or schedule (route values are passed by position, and owner addresses start with the network); every action now reads them by name, and the owner test covers export, pause and resume. The reports page queried a user "name" column that doesn't exist (names are first and last name); found by the admin menu guard, and the page is now tested with a delivery shown.
- 527 PHP tests in total (6 new; 2 ClickHouse tests run in CI); 13 front-end tests.

### Sprint 36a — Network dashboard, revenue and network CRM
Checklist items delivered here (the report builder and scheduled reports follow in 36b), each proven by tests in tests/Feature/Referrals/NetworkAdminTest.php:
1. Admin → Network dashboard: teams with a seat, networks with members, seats filled and open, referrals, accepted, won, conversion, breaches; compared with the previous period; SLA trend (referrals and breaches by day); top networks and cities. Every number opens its records.
- Revenue by type (Admin → Revenue): seat subscriptions, premium memberships, private network plans, AI credit packs, platform fees collected, less discounts, account credits and refunds, from paid invoices; compared with the previous period; the invoices behind it; CSV. Referral fees between teams are never platform revenue, and sales tax is shown but kept out. New invoice lines now carry an explicit type; older ones are classified by one tested rule.
2. Admin → Network CRM: every referral, filtered by industry, network, state, city, sender, receiver, stage and dates; 50 per page; CSV.
6. Client privacy: short client names everywhere; full contact details for one referral need a stated reason and are logged.
7. Separate permissions: the dashboard and CRM need "view referrals"; revenue needs "view revenue" (support staff see the CRM and a dashboard without revenue).
12. The admin menu's "Network CRM" and "Revenue" placeholders are now real, with "Network dashboard" added; a guard checks every admin menu link opens.
- Fixed: the intermittent test failure seen on CI in Sprint 35b. A trust-score test sat exactly on a rounding boundary (7 of 8 = 87.5%), and because each record's weight depends on its exact age, slow runs tipped it to 87 or 88. The product behaviour is right; the test now uses 8 of 9 (88.9%).
- 521 PHP tests in total (5 new; 2 ClickHouse tests run in CI); 13 front-end tests.

### Sprint 35b — Owner dashboard, command palette and shortcuts
Completes Sprint 35, each proven by tests in tests/Feature/Referrals/OwnerDashboardTest.php, tests/Feature/Platform/MenuReachableTest.php and resources/js/__tests__/shortcuts.test.tsx:
2. Owner dashboard (/app/owner/dashboard): seats filled, referrals, accepted, won, conversion, breaches (missed first contact, missed updates, disputed closes), fees overdue; compared with the previous period; top referrers and top closers; every number opens its records (same shared-definition rule as the team dashboard), with CSV. Owners only.
10. Tier-aware: in restricted networks there's no fee card, rankings use service quality, and there's no closers ranking.
11. Teams to check in with (owners only): 2+ breaches in the period or a service score below the network's challenge threshold, each with its reasons, and a one-tap, editable check-in sent to the team (at most once a week per team).
7. Command palette everywhere: main actions (send a referral, forward a lead or record a voice note, introduce a client, invite a pro, log a call, find a member, download the dashboard) alongside every screen, leaving out switched-off modules; the admin palette also reaches every Settings tab.
15. Keyboard shortcuts: N new referral; / or Cmd/Ctrl+K the palette; ? the shortcut list; G then D, I, P, F, H, E, O to go to dashboard, inbox, pipeline, feed, home, events, owner dashboard. Never while typing in a field.
14. Guards: every portal menu link must open for a real owner with every module on, and every portal page must be in the menu or palette (or on a list of pages reached from inside others, with reasons).
- Fixed, found by the new guard: the owner menu's four links pointed to pages that don't exist (they now go through /app/owner/…, which opens the owner's network or asks which); "Community" duplicated "Feed" and led nowhere; "Integrations" and "Help" led nowhere and are hidden until Sprints 44–45 and 48 build them.
- 516 PHP tests in total (6 new; 2 ClickHouse tests run in CI); 13 front-end tests (3 new).

### Sprint 35a — Team dashboard
Checklist items delivered here (the owner dashboard, command palette, shortcuts and guards follow in 35b), each proven by tests in tests/Feature/Referrals/TeamDashboardTest.php:
0. Speed margin: ClickHouse keeps pre-computed daily totals per team and network (recomputed for the days each batch touches, so re-shipped events never count twice); dashboards read those. The CI speed check now requires under 250 ms on 10 million events, a 2x margin on the PRD's 500.
1. Team dashboard (Portal → Dashboard): received, accepted, typical response time, sent, sent and accepted, won, lost, conversion, fees received, fees owed and overdue, credits earned, trust score, credit balance; an action bar with live countdowns to each deadline.
3. KPI cards compared with the previous period of the same length; charts of referrals and fees by day (from the analytics store); presets or custom dates.
4. Every number opens its records (Portal → Dashboard → any card), each record linked.
5. Saved views: named periods, one opening by default.
6. CSV (the summary, or any number's records) and PDF (the summary).
8. Each KPI is defined once, as the query for its records; the number and the list come from the same query, and a test checks every KPI against its records.
9. Short client names only in drill-downs and exports, never contact details.
12. Changes on small numbers are marked "small numbers".
13. Charts are light SVG with a "Show as table" view.
- Fixed in review: a flaky test (it also scanned the signed-in member's own email, which the test factory sometimes puts at example.com); it now checks client emails specifically, and passed 8 runs in a row.
- New guard: CI workflow files must parse (a colon in a step name once made GitHub run no jobs at all); symfony/yaml added as a development dependency.
- 510 PHP tests in total (6 new; 2 ClickHouse tests run in CI).

### Sprint 34b — Trust score
Completes Sprint 34, each proven by a test in tests/Feature/Referrals/TrustScoreTest.php:
3. Trust score from five parts, built from real records: response speed (answered before the deadline; expiring unanswered counts as late), update compliance (no missed update), conversion (won share of closed), fee reliability (paid by the due date, as payer) and outcome accuracy (wins not disputed by the sender). Weights are set by super admins in Admin → Trust score.
4. "New" under 3 accepted referrals.
6. Recomputed nightly (2:30 am), with a history row per team per night.
9. Tier-aware: fee reliability only counts where there are fees, so in Tier B it drops out and its weight is shared among the others.
10. Explained to each team on the Performance page: every part, its tip, and what doesn't have enough items yet.
11. Fair and current: the last 12 months, half weight after six months; a part needs at least 3 items to count.
12. Weight changes are previewed (teams up and down, average change, biggest movers) before saving, audited, and applied at the next nightly run.
- Shown on public profiles ("Trust score 87" or "New member"), in the member directory and on Tier A/C leaderboards; Tier B leaderboards stay service-only. Seat challenges keep using the service score.
- Fixed: Admin → AI (Sprint 29b) had no menu entry: an early placeholder marked "not ready" stopped the 29b edit from adding it. It's now in the menu, next to Trust score.
- 504 PHP tests in total (7 new; 2 ClickHouse tests run in CI).

### Sprint 34a — Analytics pipeline
Checklist items delivered here (the trust score follows in 34b), each proven by tests in tests/Feature/Analytics:
1. Event stream from every module: the referral timeline, seat history, credits, feed posts, referral fees, invoices, event RSVPs and profile statistics, shipped every minute.
2. Daily and near-real-time aggregates (daily rollups per team and per network).
5. Backfill from zero (t2t:analytics backfill), the same process as shipping.
7. No lost events: the platform's own records are the source; each source resumes from a saved position (append-only tables by id, records that change by update time); if the store is down nothing moves and the next run catches up. Fixed event keys mean re-shipping replaces rather than duplicates; fee payments arrive later as their own events.
8. No client personal data in analytics: IDs, types, amounts and times only (tested across every stored value).
13. Switchable store (Admin → Settings → Analytics): MySQL by default (a separate database recommended, e.g. DigitalOcean Managed MySQL), or ClickHouse (a Droplet or ClickHouse Cloud), with health and per-source progress.
6. (part) CI now runs a real ClickHouse; a dedicated step generates 10 million events and requires dashboard queries under 500 ms (t2t:analytics benchmark), posting the timings as a notice on the run. The ClickHouse tests fail rather than skip in CI if ClickHouse is missing.
- Hosting decision recorded: DigitalOcean (US region). DigitalOcean has no managed ClickHouse, so production starts on Managed MySQL and moves to ClickHouse on a Droplet as volume grows.
- 497 PHP tests in total (7 new; the 2 ClickHouse tests run in CI).

### Sprint 33b — AI training videos
Completes Sprint 33, each proven by a test in tests/Feature/Network/TrainingVideoTest.php:
1. Script editor with approval: draft, submit, approve. Tier A owners approve their own scripts after reading them; Tier B scripts need a platform admin.
2. HeyGen integration (Admin → Settings → Video): stock presenters and English voices only (custom "talking photo" likenesses excluded), 720p with captions.
3. Render queue and status: started on request; checked by HeyGen's signed callback and a 5-minute backup poll; one automatic retry; credits refunded if it still fails.
4. Publish as a training version. Platform admins: the video and its script (as the transcript) go onto a chosen lesson of the industry training, as a new version. Group owners: a network video shown to their members above the lessons. Either can require a retake (industry: minimum version; network: passed since the publish date). One-step rollback.
5. Estimate before rendering (150 spoken words a minute, numbers included); 50 AI credits a minute for owners, free for platform admins (cost recorded).
6. AI-drafted scripts from the network's actual rules (versioned prompt training_video_script), edited before submitting.
7. Compliance check at submit: no fee talk in Tier B.
8. Captions on the video and the transcript underneath.
9. Finished videos and captions stored on our own storage.
11. "AI presenter" label on every generated video.
- Switch: "AI training videos" (Admin → Settings → Modules), off by default, and only available while Network training is on. Studio links appear on the admin industry page and the owner overview when it's on.
- New guard test: every provider channel has a settings tab (the Video tab was nearly missed).
- 490 PHP tests in total (6 new).

### Sprint 33a — Module switches that work, one per module
Each proven by a test in tests/Feature/Platform/ModuleSwitchesTest.php:
- Admin → Settings → Modules now has a switch per module: Network training, Community, Events, Cross-industry introductions, AI lead summaries, AI message drafts, AI intake, WhatsApp and SMS bot, AI owner insights (plus Push and Pre-launch as before). Each is independent.
- Fixed: Community, Events, Cross-industry and AI switches existed but did nothing. Every available switch is now enforced: its menu entries are hidden (sidebar, command palette), its pages and actions answer 404, and its scheduled jobs and background work stop. Data is kept, so switching back on restores everything.
- Network training off removes the training requirement everywhere, Tier B included (owner's decision; on the counsel list), along with training pages and reminders; certificates are kept.
- The single "AI features" switch is split into the AI modules above; an existing installation's choice carries over to each of them on upgrade (data migration, tested against existing data). AI modules default to off. Next actions, close-likelihood and best matches are plain rules and aren't switched.
- AI owner insights off: owners still get the weekly figures, in plain words.
- Placeholders: Consumer requests, Partner directory and AI training videos are shown as arriving in a later sprint, with the switch disabled.
- New guard test: every available switch must be checked somewhere in the code.
- 484 PHP tests in total (5 new; AI and chat tests now switch on the module they exercise).

### Sprint 32b — Chat status replies, WhatsApp voice and photos, channel choice and cost cap
Completes Sprint 32, each proven by a test in tests/Feature/Referrals/ChatStatusTest.php:
5. Status replies when a referral the member sent is accepted or declined ("Your referral for Maria L. in Hurricane, UT was accepted by Hurricane Sun"), by WhatsApp or SMS.
9. Short client names only, never contact details.
10. WhatsApp's 24-hour rule: free text within 24 hours of the member's last message; outside it, the Meta-approved template set in Admin → Settings → SMS (Content SID, variables client, city, team); skipped and logged when none is set.
12. Members choose WhatsApp, text message or off (Notification settings), only with a verified phone; off by default.
11. Monthly messaging cap (Admin → Settings → SMS, with spend this month): status replies pause when it's reached; opt-outs are honoured; every attempt is logged with its outcome.
3. WhatsApp voice notes and card photos: media is fetched only from Twilio's own links (with Twilio's credentials, size-limited), read through the same service as the Drafts page (transcription, or scan, metadata removal and reading), and the conversation carries on; voice notes are echoed back ("I heard: …").
- Voice and photo reading moved into one shared service used by the Drafts page and WhatsApp (the Sprint 31b tests still pass unchanged).
- New WhatsApp sender (Twilio; development writes to the log instead of sending).
- 479 PHP tests in total (5 new).

### Sprint 32a — WhatsApp and SMS referral bot
Checklist items delivered here (5, 9's status-reply part, 10, 12, the WhatsApp voice/photo path and the cost cap follow in 32b), each proven by a test in tests/Feature/Referrals/ChatBotTest.php:
1. One Twilio number for WhatsApp and SMS (WhatsApp messages arrive as "whatsapp:+1…" on the same webhook, signature-checked).
2. Members are identified by their verified phone (existing phone verification); unverified or unknown numbers never reach the bot.
3. Conversational capture: the first detailed message becomes a draft through the Sprint 31 extractor (contacts verified against what was written); the bot then asks one question at a time for anything missing: network (numbered), client name, phone or email, city, and the network's required questions (numbered choices, yes/no, numbers, dates).
4. Draft confirmation link, and 7. one-tap confirmation: a signed link valid 30 minutes and usable once, showing the summary with one button, "My client agreed. Send it"; possible duplicates ask "Send anyway?"; problems link to the full form, which carries the bot's answers.
6. STOP, START and HELP are handled first on both channels. "cancel" is a carrier opt-out word, so it opts out; the bot uses "discard" to drop a draft.
8. Members and clients kept apart on the same number: verified member phones go to the bot; everything else goes to the existing client flow (consent YES, opt-outs).
9. Privacy: chat replies use short client names; the conversation is deleted when the referral is sent, and after 14 days at most.
11. Limits: 20 messages per 10 minutes per phone, sessions end after 30 quiet minutes, "discard" at any time.
- Done when: a member completes a referral entirely by WhatsApp and confirms it in one tap (tested over signed Twilio webhooks).
- Outside dependencies (open items): Meta business verification for WhatsApp Business, and A2P 10DLC registration for US texting.
- 474 PHP tests in total (4 new).

### Sprint 31b — Voice-note and card-scan intake
Completes Sprint 31 (items 2 and 3), each proven by a test in tests/Feature/Referrals/IntakeMediaTest.php:
2. Voice notes (Portal → Drafts): record up to 2 minutes in the browser; transcribed by OpenAI (Anthropic's API doesn't transcribe audio); the transcript is shown for the member to correct, and the corrected text is what becomes the draft. The audio is never stored.
3. Card and note photos: identified by the file's own bytes (JPEG, PNG, WebP), virus-scanned (refused if infected, or if no scanner is reachable while scanning is required), stripped of location and other metadata without re-encoding, then read verbatim by the AI (versioned prompt intake_photo_read) and passed through the same draft pipeline, so contacts come from the card's text. The photo is never stored.
- Both use the draft confirmation screen from 31a; 2 credits each (reading, then extracting), checked before anything is read; plain messages when OpenAI isn't set up, credits run out, or a photo can't be read.
- New: lossless metadata removal for JPEG, PNG and WebP (no image library needed in production); AI requests can include an image (Claude and OpenAI); OpenAI speech-to-text.
- 470 PHP tests in total (5 new).

### Sprint 31a — Email-forward intake and draft referrals
Checklist items delivered here (2 and 3, voice notes and photos, follow in 31b), each proven by a test in tests/Feature/Referrals/IntakeEmailTest.php:
1. Each member has a private, signed intake address (Portal → Drafts); a forwarded lead email becomes a draft referral. The full body is read (the forwarded part is the lead), not the stripped reply.
4. Confirmation: the send screen in draft mode, pre-filled, with fields to check highlighted; nothing is sent until the member confirms and the client's consent is given.
5. Contact details are found by code in the source and never sent to the AI; a name is used only if the source contains it; missing, uncertain or multiple values are marked for review.
6. Network and city suggested (only the member's own networks; city matched to the location list).
7. Only from the member's registered email, to a valid signed address, each email once (reuses Sprint 18b's webhook and secret).
8. Forwarded text is passed to the AI as data in a fixed-format request (versioned prompt intake_extract); malformed answers are ignored.
9. Unconfirmed drafts expire after 14 days and the original email is deleted; sending or discarding a draft deletes it at once.
10. "Draft ready" notification (new type) with a link to check and send.
11. The existing duplicate check runs when a draft is sent.
12. Processing time is recorded per intake message.
- Done when: a forwarded lead email becomes a correct draft within 30 seconds (tested).
- Credits: 1 per forwarded email. Without AI, the draft keeps the original text in the notes, with contacts filled in.
- 465 PHP tests in total (6 new).

### Sprint 30b — Best matches, owner insights, and learning whether suggestions help
Completes Sprint 30 (items 3, 5, 11 and 12), each proven by a test in tests/Feature/Ai/MatchesInsightsTest.php:
3. Best matches (no credits): when a city has no one to receive a referral, the send screen suggests seat holders in the same network within 60 miles, ranked by service score then distance, with one tap to use that city (nothing typed is lost). A referral declined or expired with no backup shows the same matches to the sender, who can send a copy on with one tap after confirming the client agrees to that business.
5. Weekly insights for network owners (Mondays, free): cities to strengthen (unplaced referrals, teams waiting for a seat), teams to check in with (slow to accept, missed updates) and rising members, with an AI-written summary from a versioned prompt on the platform's account, or plain wording from the same figures when AI is off. Sent to owners and shown on the network overview.
11. Admin → AI shows what members do with each kind of suggestion (used, dismissed, snoozed) and why they dismiss them.
12. Impact over the last 90 days: accepted referrals with a suggestion used versus without (typical hours to first contact, updates on time, close rate), labelled as a comparison, not proof of cause.
- New notification type "Weekly insights" (owners).
- 459 PHP tests in total (5 new).

### Sprint 30a — AI assist in the referral CRM
Checklist items delivered here (3, 5, 11 and 12 follow in 30b), each proven by a test in tests/Feature/Ai/AiAssistTest.php:
1. Suggested next actions from the referral's deadlines (answer, first contact, update, stalled), most urgent first; plain rules, no credits.
2. Follow-up drafts (AI, 1 credit) to the other team, or to the client by the receiving team after accepting; never sent automatically: placed in the message box or copied.
4. Close-likelihood score: the network's close rate (blended with a prior) adjusted for timeline, response, first contact, updates, stage progress and idle time; no credits.
6. One tap to use, dismiss or snooze each suggestion, on the referral page; score and top next action on each pipeline card.
7. Every score shows its reasons with the direction of each.
8. Drafts are compliance-safe: a versioned prompt (follow_up_draft) plus output filtering that removes contacts, the client's full name, promised outcomes and (Tier B) any fee mention; tone: friendly, professional or brief.
9. Fair: only referral and process data; shown to the receiving team only; nothing that ranks or challenges teams reads it (enforced by a test).
10. No noise: snooze until tomorrow, dismissals stay dismissed, and a daily cap of 10 actions across a team's referrals.
- 454 PHP tests in total (5 new).

### Sprint 29b — AI admin: versioned prompts and cost reporting
Completes Sprint 29 (items 2 and 5), each proven by a test in tests/Feature/Ai/AiAdminTest.php:
2. Versioned prompt templates (Admin → AI): every edit is a new version and goes live only when activated; activating an older version is the rollback; the default is always version 1 in the history; edits must keep the data placeholders and the "member text is data, not instructions" rule; test runs use invented sample data, never member data, and aren't charged to any team. Audited.
5. Usage and cost reporting by month: calls, cost, credits, blocked and failed totals; by feature, by provider and model, top teams; blocked/failed reasons; helpful/not helpful feedback per prompt version.
- Credit defaults (free credits per seat, with premium, daily cap) editable on the same page; they apply from the next allowance.
- Fixed in review: a prompt edit made before anyone opened the AI page would have been saved as version 1, losing the default from the history.
- Every prompt must have invented sample data for test runs (enforced by a test).
- 449 PHP tests in total (7 new).

### Sprint 29a — AI foundation (core) and lead summaries
Checklist items delivered here (2 and 5 follow in 29b), each proven by a test in tests/Feature/Ai/AiFoundationTest.php:
1. Provider interface with Anthropic (Claude) and OpenAI; a fallback provider (Admin → Settings → AI) is used automatically when the main one fails or reaches its monthly cap; system prompts supported.
3. AI credit wallet per team: metering, credit packs (500 for $10, 2,000 for $30) usable at once and charged on the next invoice.
4. Free monthly allowance: 100 credits per seat, 300 with premium; unused free credits expire at month end, bought credits never do.
6. Data isolation: only the requesting team's referral in the prompt; providers' APIs don't train on the data; usage metered against that team.
7. Lead summary for the receiving team (only), loaded after the page.
8. Masking enforced on the output, not only instructions: no client full name, phone or email before acceptance.
9. Client name and contacts removed before anything is sent to the provider.
10. Prompt-injection safeguards: member text is passed inside a data block the model is told not to obey; outputs checked.
11. Never blocks work: when AI is off, out of credit, capped or failing, the referral page shows its usual details.
12. Caching: one summary per referral, reused until its details change.
13. Spend protection: per-provider monthly caps plus a per-team daily cap (200 credits).
14. Labelled "AI summary · check the details", with helpful / not helpful feedback.
15. Tier-aware: Tier B summaries never mention fees (instruction plus output filter).

### Reachability fixes found by a new audit
A new guard test (tests/Feature/Platform/RoutesReachableTest.php) fails when any member or admin route has no page or server-built link. It found features whose server side worked and was tested, but which members could not reach:
- Billing: the "Switch to annual / monthly" control per seat (Sprint 22b-1) and the premium membership switch (Sprint 22b-2) were missing from the page.
- Events: owners had no edit form (Sprint 27; revised calendar invites now reachable).
- Referral page: link to download the signed agreement PDF (Sprint 16b-1).
- Earnings: the payer's "Dispute" button for a fee still due (Sprint 20b-2).
- 442 PHP tests in total (9 new).

### CI: pinned runners
- GitHub's ubuntu-latest moved to Ubuntu 26, where the share-card image packages failed to install (tests never ran). All CI jobs are now pinned to ubuntu-24.04, so runner upgrades are deliberate and tested. The package step was in fact hanging on the runner's Azure mirror: each attempt is now time-limited, falls back to the official Ubuntu archive, retries and skips extras; the test job's limit is 15 minutes. Because both mirrors were unreachable, the step is now non-blocking: the rendering test skips itself without the tool, and the run shows a "Share-card rendering not tested" warning so the gap is visible.

### Sprint 28 — Cross-industry introductions
Checklist (PRD scope and agreed additions), each proven by a test in tests/Feature/Referrals/IntroductionsTest.php:
1. Introduce a client to the seat holder of another industry in the same city, from a referral (client details carried over where the team may see them) or directly. Only from a network the member belongs to and is trained in.
2. Consent and tracking reuse the referral flow: routing, acceptance, deadlines, pipeline, messages, closing and the service score.
3. A fee applies only when both industries allow fees (RESPA prohibits referral fees between settlement-service providers in either direction); otherwise it is a credited introduction. The agreement matches: credited introductions drop the fee clause and say no money changes hands.
4. Done when: an introduction into a restricted industry can't carry a fee (none calculated, none can be proposed) but does award credits.
5. "Often needed together" suggestions for the client's city, with who holds each seat.
6. Introduce one client to several industries at once, with consent naming each business; each introduction is tracked separately.
7. Plain explanation of whether a fee can apply for each pairing, in the form and on the referral.
8. Connector badge: 3+ accepted cross-industry introductions in 90 days, with its rules on the Badges page.
9. Admin → Introductions: allow or block specific industry pairs, each with a required counsel note (audited); blocked pairs are neither suggested nor sendable.
10. Cross-industry credits count in the overall balance (waitlist ranking) and are labelled in the Credits history.
- Stricter than the PRD (agreed): fees need both industries to allow them, not only the receiving one. For counsel review.
- Fixed in review: the "introduced from" network wasn't passed into the save, so every introduction would have lost its fee rule; a test could have passed on an empty agreement and now checks real text.
- 433 PHP tests in total (8 new).

### Sprint 27 — Events and meetups
Checklist (PRD scope and agreed additions), each proven by a test in tests/Feature/Community/EventsTest.php:
1. Events (owners): title, date and time in a chosen time zone, online with a video link or in person with a location, length, description.
2. RSVP: going, maybe, can't go.
3. Reminders a day and an hour before (once each), in each member's own time zone.
4. Calendar invites (.ics) emailed on "going", written in UTC so every calendar shows its owner's local time; "Add to calendar" download too.
5. Attendee list, marking who came.
6. Post-event notes (client contact details masked).
7. Changes send a revised invite (same event, higher revision) and cancellations remove it from calendars; members are told.
8. The video link is shown only to people going, from 15 minutes before the start until the end.
9. Capacity for in-person events, with a waitlist; a freed place goes to the next person, who gets the invite.
10. Recurring events, weekly or monthly on the same weekday ("first Tuesday" stays a first Tuesday; a 5th becomes the last), each date with its own RSVPs.
11. Each new event is posted to the network feed with one-tap "I'm going".
12. QR check-in at in-person events (opens an hour before); the owner shows the code at the door.
13. "Who you met" after the event: each attendee sees the other attendees' teams to follow up.
14. Times shown in each viewer's own zone, with the event's zone alongside.
- Time zones: members can now choose their time zone (notification settings); until they do, it follows their team's city (state plus the split-state rules: El Paso, the Florida panhandle, East/West Tennessee and Kentucky, and others; Arizona has no daylight saving). A member's own choice is never overwritten. Existing members are back-filled from their team's city. Quiet hours now use the right zone too (everyone had been on the America/Denver default).
- Fixed before release: the time zone lookup used a non-existent column name, which would have crashed the production migration's back-fill; it was found by running the migration against a database with real seats.
- 425 PHP tests in total (11 new).

### Badges awarded daily
- New badges are awarded in the daily run, so recognition follows the achievement; badges are removed only at the monthly re-check on the 1st (earned, not permanent). Badge rules and the Badges page say so. 414 PHP tests (1 new).

### Sprint 26b — Directory, badges, leaderboards and monthly recap
Checklist (PRD scope and agreed additions), each proven by a test in tests/Feature/Community/RecognitionTest.php:
1. Member directory (Portal → Directory): teams in your networks, searchable by city, network, specialty, language and badge. Teams set specialties (from their industry families' lists, plus "Other") and languages (standard list, validated) on the Team page; both show on public profiles.
2. Badge engine awarding from the last 90 days of activity: Fast Responder (typical response under 2 hours over 5+ referrals), Top Closer (3+ confirmed wins and a 40%+ win rate), Top Referrer (top 10% of the network by referrals sent and accepted), Perfect Updates (5+ accepted referrals, no missed update).
3. Top giver (per network) and Network builder now run through the same engine; profiles show all badges from it.
4. Badges page (Portal → Badges): exactly how each badge is earned and how it is kept.
5. Re-checked on the 1st of each month: badges no longer earned are removed (history kept).
6. Leaderboards (Portal → Leaderboards): last month, frozen on the 1st, and all-time, per network.
7. Tier-aware: restricted (Tier B) networks rank service quality only (service score, typical response time, updates on time), never referral counts.
8. Monthly recap on the 1st for every member of each network: the month's activity (service-only wording in Tier B), the top of the board, and badges gained or to win back. New notification type "Monthly recap".
- New guard test: no migration puts a column note after a foreign key (a MySQL-only failure that slipped in twice).
- 413 PHP tests in total (8 new; 2 updated for engine-awarded badges).

### Sprint 26a — Community feed
Checklist (PRD scope and agreed additions), each proven by a test in tests/Feature/Community/FeedTest.php:
1. Group feed with posts, comments and reactions (like, celebrate, thanks; tap again to undo); members only.
2. Pinning by network owners; pinned posts lead the feed.
3. Owner announcements: owners only, pinned, and the one kind of post every member is notified about at once.
4. Report a post or comment (one report per person); hidden automatically at 3 reports; owner moderation queue with reasons; restore (clears reports) or remove; audited.
5. Word filter (admin-editable list); blocked words are starred out.
6. Client phone numbers and emails masked automatically in posts and comments (same masking as referral messages).
7. "Ask the network": a post for a city; replies from the team holding that city's seat are marked "Covers this city", the asker is told, and only the asker gets a one-tap "Send the referral" that opens the send form pre-filled (counted for that team's profile analytics).
8. Win announcements from a confirmed Won referral, posted only when both teams agree, with fixed wording and no client details.
9. Digest instead of noise: daily or weekly (each member's choice; weekly on Mondays; default weekly; off available), sent only when there's something new. Mentions (@team-name) and replies notify instantly; plain posts don't ping anyone.
10. Mobile-first feed with endless scroll (20 at a time) and real-time "new posts" over Mercure (private channel per network for seat holders, owners and staff; 30-second check when real-time is off).
- Fixed in review: a column comment placed after a foreign key would have failed on MySQL (all migrations checked); new users now default to the weekly digest on the model itself.
- 405 PHP tests in total (8 new).

### Sprint 25c — Completing two Sprint 25 recommendations
- Profile analytics now count members' referrals too: "Send a referral" on a profile tags the send form, and the referral counts in that team's profile analytics only if it actually reached them (non-member leads were already counted).
- Invite leaderboards are now one per network, each showing invitees who joined and those up and running (verified with a first referral accepted) this year, instead of one combined list of fully qualified invites only.
- 397 PHP tests in total (1 new, 2 extended).

### Sprint 25b — Invites and rewards
- Invite link per team (/join/{code}): remembered through sign-up ("{team} invited you" on the sign-up page); self-invites are ignored.
- Inviter reward: one free month (account credit at the inviter's seat price, to whoever pays for that seat) once the invitee's licence is verified and they've accepted their first referral, so fake sign-ups earn nothing. Checked when a licence is verified and when a referral is accepted, plus a daily safety sweep; paid exactly once. Capped at 12 a year per team.
- Tier-aware: an inviter holding a seat in a restricted (Tier B) industry never receives anything of value; invites count towards the "Network builder" badge (3+ invitees up and running), shown on profiles.
- Group owners earn one free month for every 5 new paid seats in their network (each seat counted once, when it first becomes paid).
- Admins change the reward months, the yearly cap and the owner's seats-per-reward in Admin → Billing.
- Invites page (Portal → Invites): the link, everyone who joined through it with their status and reward, and the network's "Network builders this year" leaderboard.
- Non-members who refer a client from a profile are thanked and invited to join through that team's link (so the team earns the invite reward).
- New notification type "Invite rewards". Fixed in review: invite notices used the owner-announcement template ("News from your network"), hiding the message. A new guard test checks every notification sent with a headline uses a template that shows it.
- 396 PHP tests in total (7 new).

### Sprint 25a — "Refer to me" public profiles
- Public team profile at /t/{team} for teams holding a seat: logo, networks and cities, verified licences, service score (5+ referrals), ratings (3+), referrals closed, public thank-you notes and the Top giver badge; call and website buttons. Search-ready (LocalBusiness structured data, canonical address, sitemap) and checked against the same answer-engine rules as other public pages. Teams can hide their profile.
- Web address per team, created before the first save; it follows renames until the profile has been visited or shared, then never changes, so links and printed QR cards keep working.
- QR code (SVG, via bacon/bacon-qr-code), share link, copy-ready email signature with a "Refer a client to us" button, and a printable QR card (PDF): Portal → Share profile.
- Profile analytics: visits (once per visitor per day), QR scans, link clicks and referrals, last 30 days.
- "Refer a client to us": members go to the network send form already set to the team's network and city (so agreements, fees and credits apply); non-members' referrals pass spam checks (hidden honeypot, timing check, 5 per hour per address, duplicate check over 30 days) and are only passed on after they confirm by email. The team is notified ("Leads from your profile") and manages them on Portal → Profile leads.
- Fixed in review: the address would have been frozen to the person's name used at sign-up; generating it saved the team twice (6 extra queries per sign-up); a formatter change had silently undone an edit (caught by tests).
- Query budget for the portal home on a first visit is 23 (was 22): the one new query checks a new team's web address isn't taken, once per team.
- 389 PHP tests in total (6 new).

### Sprint 24b — What credits are for, plus nurture additions
- Credits earn standing, never money (in Tier B industries anything of value for referrals is prohibited by RESPA; redeeming credits stays off and could be enabled only for Tier A after counsel sign-off).
- Waitlist ranking: reciprocity adds up to +15 for giving (3 per credit) or takes up to −10 for only taking (still 0–100); rankings refresh whenever credits change.
- Challenge fairness: a holder with a balance of +5 or more in that network gets 10 extra days before a seat challenge can start (the service score itself is unchanged).
- Top giver badge on profiles: the top 10% of each network by balance (at least one, once three or more teams have given), as of the start of the month so it refreshes monthly.
- Monthly report card: referrals given and received, balance, and rank in the network.
- Credits page (Portal → Credits): every entry with the referral that earned it and a running balance.
- Client check-in emails for Future leads every 60 days ("Still planning?"), only with an email address and confirmed consent, with a one-click signed "stop these emails" link honoured permanently; stops when the lead upgrades or closes.
- Monday digest for referring teams summarising their Future referrals (no client contact details).
- The trust score (Sprint 34) will include reciprocity as a factor.
- 383 PHP tests in total (6 new).

### Sprint 24 — Reciprocity credits and earnings
- Credit ledger: +1 for each referral a team sends that is accepted, +2 bonus when it closes as Won (confirmed), −1 for each referral a team accepts. Rates are group rules (admin group editor; shown on the owner's overview). Each entry belongs to one referral and is recorded once, so balances always match the referral records (verified by recomputing from the referrals in tests).
- Give/get on profiles: referrals given (accepted) and received, and the credit balance.
- Minimum-balance rule (off by default): when an owner switches it on, teams below the threshold (default −5) are flagged on the owner's overview. Flagged, never blocked.
- Earnings dashboard (Portal → Earnings), net of platform fees and computed from the fee records: expected, received this year and all time, overdue, referrals in progress, and breakdowns by network and by partner team; plus the team's give/get.
- Year-end export: the whole year as CSV, and a PDF summary for the accountant (gross referral fees received, platform fees, net earnings, fees paid to other teams, and every fee in the year).
- Wording fix: the challenge threshold is the service score (Sprint 19), not the trust score; labels corrected.
- Data: credit_ledger. Earnings are computed live from the fee records rather than stored as snapshots, so they can never drift from the records.
- 377 PHP tests in total (4 new).

### Sprint 23 — Long-term nurture referrals and client portal
- Lead temperature from the form's timeline answer: hot (within 30 days), warm (1–3 months), future (later, or just exploring).
- Future leads are never lost: once accepted, the receiving team gets a monthly check-in prompt ("Future lead check-ins", its own notification type) until the lead is upgraded, closed or lost. One tap: still nurturing (optionally choosing the next check-in date), ready now, or lost (closes it with the reason).
- Protection period (from the group's rules, default 12 months) starts on acceptance and is extended by every "still nurturing" check-in; never shortened.
- Automatic temperature upgrade: Future becomes Hot when the receiver marks it ready or the client says so from their page; the monthly prompts stop and both teams are told.
- Client portal (the client's private page, linked from the consent confirmation): "Meet your pro" with logo, team name, leader's first name, bio, service area, verified licences and training badge, Call and Website buttons; the current next step; when they consented; and a check-in: ready now, still planning, or no longer need help (the pro decides what happens next).
- Nurture page (Portal → Nurture): long-term leads received (next check-in, last update, protected until) and referred (progress only; no client contact details for the referring team). A Nurture panel on each referral shows temperature, dates, check-in buttons and history.
- Data: nurture fields on referrals (temperature, next check-in, protected until) plus nurture_touchpoints; the portal reuses the client's existing private link (same outcome as the PRD's three tables, less to keep in sync).
- Fixed in review: nurture notices used the "Progress updates" wording template, so they would have read "Update on {client}".
- 373 PHP tests in total (5 new).

### Sprint 22b part 2 — Plans, Stripe Tax, card-expiry warnings and admin billing
- Premium membership (per team; switched on the Billing page) and private network plans (per owning company) at default prices ($19 and $49 a month), prorated by day from their start, editable in Admin → Billing.
- Stripe Tax switch (off until launch): when on, sales tax is calculated by Stripe for each invoice and shown as its own line. If Stripe can't calculate it, the invoice still goes out without tax and the error is reported, rather than blocking the payer.
- Card-expiry warnings 30 days before a saved card expires, once per card.
- Admin → Billing (billing.manage): revenue this month and year (net of refunds), free months credited in the last run, failed payments, accounts needing a new card, platform fees collected; switches and plan prices; coupons (create, switch on/off); refunds through Stripe, full or partial, never more than was paid, with a required reason the payer sees, audited. The platform-fee collection switch stays super-admin only.
- Fixed in review: premium start was stamped with the database server's clock instead of the application's.
- 368 PHP tests in total (5 new).

### Sprint 22b part 1 — Annual prepay, discounts, coupons, credits and platform fee collection
- Annual prepay per seat (Billing page → "Switch to annual"): billed on the next monthly invoice at 12 months less the group's free months (default 2), covering the 12 months from the start of the coming month once paid; monthly lines stop while covered. A covered month with no referral offered becomes an account credit, so annual payers keep the value guarantee.
- Multi-city discounts per network, by how many of its seats the payer holds (highest tier reached; off by default).
- Coupons (percentage or amount off, number of months, usage limit, expiry): redeemed on the Billing page, one active per account, with clear messages for invalid, expired or used-up codes.
- Account credits, used last and never taking an invoice below zero; credits from re-running a month are never added twice.
- Platform fee collection: platform fees owed on referral fees the team has received are added to its next monthly invoice as their own lines, only while a super admin has collection switched on (`billing.platform_fee_collection`), and marked paid when the invoice is paid.
- Order on every invoice: seat lines, multi-city discounts, coupon, account credit.
- 363 PHP tests in total (5 new).

### Sprint 22a part 2 — Monthly invoices, charging, retries and reactivation
- Monthly billing in arrears on the 1st: one invoice per payer (a company gets one for all its branches), one line per seat for the days it was billable: after its own free trial and while not inactive, prorated by day, at the founding or regular seat price. A month in which no referral was offered to a seat is free ("Free month: no referral was offered to this seat"), where the group's value guarantee is on. Safe to re-run: one invoice per payer per month.
- The saved card is charged off-session through Stripe, with a per-attempt idempotency key so retries can never double-charge. If the bank asks the customer to confirm, they're told and "Pay now" opens Stripe's authentication.
- Failed payments: the seats move into the agreed lifecycle (grace, inactive, released), payment is retried on days 3 and 5, and payers are told each time. No card at the end of a trial is treated the same way. After three failed invoices in 12 months, a new card is required before reactivation; saving a new card clears it.
- Paying (a retry, "Pay now" or a Stripe webhook) reactivates seats instantly, and a seat whose trial has ended becomes a paid, active seat.
- Branded PDF invoices with clear line items; the Billing page lists invoices with status, PDF and "Pay now".
- Stripe webhooks now act on payment results for our invoices (signed, handled once).
- 358 PHP tests in total (9 new), with Stripe's API faked.

### Sprint 22a part 1 — Billing accounts, saved cards and trial notices
- Billing accounts per payer: the holding team, or its company for company-paid seats. Each has a Stripe customer, created on first use (idempotent).
- Saved cards through Stripe's own secure form (Payment Element with a SetupIntent for off-session charges): card details never reach our servers; we keep Stripe's reference plus brand, last four digits and expiry. A card is saved only after checking it belongs to that account's Stripe customer.
- Billing page (Portal → Billing): each account the person pays for (their team; their company if they run one), its card, and every seat it pays for with price, founding badge, free-trial end and status. Leaders and assistants manage team billing; the company admin manages company billing.
- Trial notices 14, 7 and 1 days before each seat's free trial ends (once each), saying whether a card is on file; company-paid seats tell the company admin and the city leader.
- Stripe keys come from Admin → Settings (publishable key, secret key, webhook secret). Stripe's script, frames and API are allowed by the security policy on billing pages only.
- Billing design: our own monthly billing on top of Stripe cards and charges (each seat has its own trial date; a month with no referral offered is free; companies get one invoice). Monthly invoicing, charging, retries and reactivation come in part 2.
- 349 PHP tests in total (6 new).

### Sprint 20b part 2 — Dispute centre and team track record
- Dispute centre (group page → Disputes; admins for every network): disputed closes and fees in one place, with both sides' reasons, the earnings and value, and links to the timeline, messages and signed agreement.
- Disputed close: the owner confirms it (the fee and the client's question follow) or reopens the referral at the stage it was in before Won.
- Fee disputes: the paying team can dispute a fee that's still due. The owner confirms it as due, adjusts it (never above the original; the platform fee is recalculated from the new amount) or waives it (no platform fee). Every decision needs a note both teams see, and is audited.
- Track record on the team profile (preview now, public profiles in Sprint 26): referrals closed, average rating once there are at least 3 ratings (with the count), total closed value only if the team chooses to show it (Team page), and thank-you notes the referring team made public.
- 343 PHP tests in total (3 new).

### Sprint 20b fix — Fees are based on the receiving team's earnings; platform fee from the referring team's fee
- Corrected (reported by the product owner): a percentage referral fee is a share of the receiving team's earnings from the referral (in real estate, their commission), never of the sale or job price. Example: B earns a $5,000 commission on a $100,000 sale; at 30%, A earns $1,500 (not $30,000).
- At Won, the receiving team enters the sale or job value (for the record) and their earnings from the referral; earnings are required whenever a percentage fee applies.
- Platform fee: from the admin's platform fee rule (group override, else industry default; percentage or flat; Tier A only), taken from the referral fee the referring team earns and never more than it. Example: 10% of $1,500 = $150, so A nets $1,350. Owed only once the referring team confirms receipt (billed with their account in Sprint 22); never on a fee that isn't received.
- Wording everywhere: "30% of the receiving team's earnings from this referral" on screens; the agreement says "30% of the gross earnings the receiving party receives from this referral (for example, its commission)" so the basis is unambiguous. Flat fees read "$500 per referral that closes".
- Statements, the Earnings page and the CSV show the receiving team's earnings, the referral fee, the platform fee and the referring team's net. The admin platform-fee screen now takes dollars (not cents) and explains when the fee is charged.
- 340 PHP tests in total (the fee tests are rewritten around the real-estate example).

### Sprint 20b part 1 — Referral fees
- Open (Tier A) networks only: the group owner sets the default referral fee, a percentage of the closing value (up to 90%) or a flat amount, plus the days to pay (default 10). The agreement states it in words ("25% of the closing value"). Restricted and directory industries can't have fees.
- A different fee for one referral: either team proposes, the other accepts, before anyone signs; the unsigned agreement is regenerated to state the fee actually agreed. After a signature the fee is fixed.
- When a Won close is confirmed, the fee is calculated and a PDF statement is issued to both teams (only they can download it). The receiving team pays the referring team directly and marks it paid (with an optional payment reference); the referring team confirms receipt. Team to Team never holds the money.
- Reminders to the payer on the due date and a week after, once each.
- Earnings page (Portal → Earnings): to pay, to receive, received this year, each fee with its statement and actions, and a monthly CSV export for the accountant.
- 340 PHP tests in total (5 new).

### Sprint 20a — Closing confirmation, ratings and thank-you
- A Won close (with its date and value) asks the sender to confirm it, or dispute it with a reason (the receiving team and group owners are told). Undisputed closes confirm themselves after 7 days. Moving the referral back to an open stage reopens it.
- Once confirmed, the client is asked one optional question ("How was your experience?") through a private link: by email when we have it, by text only where client texting is approved and the client confirmed consent. One rating per client.
- Ratings both ways after closing: the sender rates the receiver (overall, plus communication, speed and client outcome), the receiver rates the sender (overall, plus referral quality). One per side, editable for 7 days; teams in the same company can't rate each other. Ratings feed the trust score (Sprint 34).
- Thank-you: the receiver can thank the referring team after closing; it shows on the sender's profile only if the sender chooses.
- 335 PHP tests in total (5 new).

### Sprint 19b — Seat challenges
- Seats are earned: when a holder's service score stays below the group's threshold (default 70) for the challenge period (default 60 days), the top waitlisted team challenges for the seat. Checked daily.
- Fairness guards: a holder's first 90 days are exempt; a score needs at least 5 referrals (otherwise nothing is tracked); approved time off pauses the clock; recovering above the threshold at any daily check resets it.
- The holder gets 30 days with a clear target ("reach 70 by …") and the actions that would help most. Recovered: the challenge closes. Not recovered: the seat passes after a 7-day appeal period, and the former holder becomes backup (if the slot is free), joins the waitlist, or leaves, as they choose.
- Appeals go to the group owner, who keeps the seat with the holder or moves it, with a note both teams see; the seat stays put until then. Admins can decide any challenge or cancel one (audited).
- Group owners and admins (group page → Seat challenges): seats at risk with days below the threshold, open challenges, appeals and outcomes. Holders and challengers see their challenge on the Performance page. Every step is notified and recorded as seat events.
- 330 PHP tests in total (4 new) covering the full lifecycle across 180+ simulated days.

### Sprint 19a — Service score, report cards, early warning and time off
- Service score (Portal → Performance), out of 100 over a rolling 90 days, in four visible parts: answered in time, first contact on time, kept the sender updated, closed the loop. Each part shows the numbers behind it ("4 of 5") and the page says what would help most. No score until 5 referrals, so a quiet period never counts against anyone; a part with nothing to count is left out rather than given free marks.
- Monthly report card on the 1st for every seat holder (received, accepted, won, sent, average time to accept, score, what to improve), by email and in the portal, kept for a year.
- Early warning: a friendly note when a seat holder's score drops below 75 (at most monthly), with the one or two actions that would help most.
- Approved time off (up to 31 days at a time): new referrals go to the backup, and referrals during those days don't count towards the score.
- Fixed in review: the score counted a team's sent referrals as received; a team that never accepted scored 75 (parts with nothing to count defaulted to full marks); the daily job loaded team leaders one by one.
- 326 PHP tests in total (4 new).

### Sprint 18b — Attachments and reply by email
- Attachments on referral messages: up to 3 files (photos, PDF, Word, Excel, CSV, text; 10 MB each) in private storage. Each file is virus-scanned in the background by ClamAV (streamed over its network protocol) and can only be opened once scanned clean; infected files are moved to quarantine and never served. The receiver sees file names only until they accept. Downloads use short-lived signed links, are always downloads (never rendered in the browser) and are refused to anyone outside the two teams.
- Production runs a ClamAV container; if no scanner is reachable, files wait (ATTACHMENTS_REQUIRE_SCAN=true by default).
- Reply by email: message notifications about one referral carry a personal, signed Reply-To (reply+…@MAIL_INBOUND_DOMAIN), so pressing Reply answers in the referral's conversation; bundled emails give each item its own reply link. Inbound webhook (/webhooks/inbound-email) understands Postmark's parsed JSON or a simple {to, from, text, message_id}, is protected by MAIL_INBOUND_SECRET, strips quoted history and signatures, accepts only the member's registered email on a referral they can see, and handles each email once. Replies go through the normal message path (masking, notifications, real-time).
- 322 PHP tests in total (8 new), including the ClamAV protocol against a local stand-in that flags the standard EICAR test file.

### Sprint 18a — Real-time conversations
- Real-time updates through Mercure, the hub built into FrankenPHP (our production server), using Laravel 13's own Mercure broadcaster and Laravel Echo: no extra service or container, plain HTTPS (passes proxies and firewalls), automatic reconnects. Laravel Reverb could not be used: every Reverb release requires an older HTTP library than our Guzzle 8.
- Private channels: each team listens to its own channel; a referral's channel is only for the two teams on it (checked through the real driver in tests). Events say only "referral X changed"; the page then reloads its data through the normal request, so masking and short client names always apply. A 10-second refresh takes over if real-time is off.
- Typing indicators and "Seen" read receipts between the two teams only; live unread badges on Inbox and Sent.
- Quick replies (defaults, editable by leaders and assistants on the Team page), search within a conversation and across the team's conversations (same privacy rules), and mute per thread (deadline reminders still arrive).
- Production: BROADCAST_CONNECTION=mercure and MERCURE_JWT_SECRET (32+ characters), served over HTTPS.
- Verified end to end on a real FrankenPHP server: sign-in, channel authorisation (cookie issued), subscription, and a message delivered instantly with no client data in the event. That check found two production-breaking issues no unit test could: Octane wrote the hub key as an unexpanded placeholder (every token refused; we now pass the resolved key), and token audiences were relative while Mercure 1.0 checks the full hub URL.
- Also fixed in review: blank lines in the quick-replies editor blocked saving; the live event loaded partial team data onto the referral and broke the notification after it.
- 314 PHP tests in total (8 new).

### Sprint 17b — Pipeline board and owners' pipeline editor
- Pipeline board (Portal → Pipeline): the team's accepted referrals in stage columns, one network at a time, with counts and "needs attention" flags (call due, first contact overdue, update due, over time in stage) and a "Needs attention only" filter. Drag and drop between columns on desktop; on a phone, swipe between stages (one column fills the screen). Every card also has a "Move to…" menu; Won and Lost open the closing prompt (date and value, or reason).
- Group owners edit their network's pipeline (group page → Pipeline stages): rename, add, reorder and remove stages, set what the client sees and an optional time limit per stage, or start again from the industry's stages. The editor keeps the rules (first stage open, one Won, one Lost).
- Safe for work in progress: a stage that still holds referrals can only be removed once the owner chooses where those referrals go; they are moved with a timeline entry. Every save is a new version, audited, and seat holders are told.
- Admins can lock a network's pipeline (owners then can't change it; admins still can).
- 306 PHP tests in total (4 new).

### Sprint 17a — Working the referral: stages, calls, deadlines and nudges
- Accepted referrals move through the group's (or industry's) pipeline. A Progress panel shows the stage path; the receiving team moves it on, posts progress notes, and the sender is told each time ("Hurricane Sun: Tom Brennan is now at “Site survey”"). Stages can carry a client-friendly label and an optional time limit (editor in 17b).
- "Log a call": one tap records first contact, stops the first-contact clock, and moves a brand-new referral to the first working stage.
- Stage prompts: Won asks for the closing date and value (kept for closing and fees in Sprint 20); Lost asks for a reason the sender sees.
- Deadlines (every 15 minutes, each reminder once): a reminder 2 hours before first contact is due and a recorded miss after it; a gentle "No update for 6 days" a day before the update deadline and a recorded miss after it; a nudge when a referral sits in a stage past its time limit. Misses are on the timeline for the trust score.
- Sender's "Nudge for an update" button, at most every 3 days, shows when the next nudge is possible.
- The client status page shows the current stage in plain words.
- Fixed in review: timeline entries showed raw codes ("call_logged", and the consent and signing events from 16b); now "Logged a call", "Moved to Contacted", "Client confirmed", "Signed the agreement", with notes shown.
- 302 PHP tests in total (7 new).

### Sprint 16b part 2b — Client consent by text and group message wording
- Consent by text: senders can tick "Also text my client to confirm". The client gets one text naming the referring team, the kind of pro and the city, with a confirm link and STOP wording; they confirm by tapping (a confirm button, so link previews can't confirm for them) or by replying YES. The referral is then marked "Client confirmed" (consent method changes from sender-attested), the client is texted their status-page link, and the sender is told. Senders can also ask later from the referral page.
- Safeguards: client texting is off per industry until an admin switches it on with a note recording who approved it (audited); one consent text per referral; opted-out numbers are never texted; YES replies are matched only to requests from the last 7 days and only through the signed Twilio webhook.
- Group message wording: group owners reword the referral messages for their network (new referral, accepted, declined, messages, agreements) for email, in-app and push, plus a separate text version, falling back to the industry's wording. Placeholders the message can't fill are refused with a list of the ones it can.
- Fixed in review: a group owner's wording reached email but not in-app or push.
- 295 PHP tests in total (5 new).

### Sprint 16b part 2a — Messages, one-tap accept and the client status page
- Messages on every referral, built into the platform (no third-party chat): only the two teams can read or post; new messages appear every 10 seconds while the referral is open; the other team is notified by email, push and in-app with an excerpt, respecting their preferences and quiet hours. Messages are part of the referral's record.
- Privacy: phone numbers and emails in messages are masked for the receiver until they accept ("[phone shown after accepting]"); notifications carry the masked excerpt and the client's short name. Dates, budgets, reference numbers and ZIP codes are left alone.
- One-tap accept: the "new referral" email or text links to a signed confirm screen (valid until the deadline, only for the current receiver). It never accepts on open, so email link scanners can't accept by accident; it can't be used twice, and an old link stops working once the referral moves to the backup.
- Client status page: a private link (random token, never indexed) the sender can copy and send, showing who introduced the client, who will contact them with their verified-license and "Network trained" badges, and the expected first-contact time. Sent automatically once the client confirms consent by text (part 2b).
- 290 PHP tests in total (4 new).

### Sprint 16b part 1 — Agreements signed in the app
- When a referral is accepted (Tier A and B), the counsel-approved agreement for the group or industry is generated with both teams, their leaders, verified license numbers, the client, the city and the receiver's state addendum. Its text is fingerprinted (SHA-256) so any later change is refused at completion.
- Built-in e-signature: each team's leader reviews a plain-English summary and the full text, agrees to sign electronically and types their full name; time, IP address and device are recorded. When both have signed, a PDF with a signature certificate is stored privately and both sides are told; only the two teams can download it.
- If no agreement version has been approved by counsel yet, the referral goes ahead and the agreement waits, with a clear note on the referral.
- A reminder to the side that hasn't signed after 24 hours (once). New notification type "Referral agreements".
- Inbox lists waiting referrals first, soonest deadline on top, with under-2-hours highlighted.
- Fixed in review: directory (Tier C) networks could route referrals between members (they now never do, and don't appear on Send); two notifications would have shown unfilled placeholders such as "{team}" (now covered by a test over the whole referral flow); license text was joined with SQL "||", which means OR on MySQL.
- 286 PHP tests in total (7 new).

### Sprint 16a — Sending and accepting referrals
- Send a referral (Portal → Send referral): pick the network and the city where the client needs help; a routing preview shows who will receive it (holder or backup), their average time to accept, and the backup. The industry's (or group's) referral form is shown field by field; required answers are checked; the client's consent is recorded with its exact wording and time.
- Only teams approved into the group can send, and the training gate applies to senders. Sending to your own territory is refused. A duplicate-client guard warns when the same client (phone or email) was referred in the network in the last 90 days.
- Routing: the seat holder receives it, or the backup when the holder is inactive or hasn't finished required training.
- Accept or decline within the group's deadline (24 hours by default), with a reason for declines. A decline or a missed deadline passes it to the backup automatically (checked every 15 minutes); if no backup is available, it closes and the sender is told why.
- Privacy: until they accept, the receiver sees the client as "Tom B." (title, inbox, notifications) and contact details stay hidden; outsiders can't see a referral at all.
- Inbox and Sent with live countdowns; referral detail with the answers, notes, consent record and an activity timeline (sent, declined, passed to the backup, accepted, deadline missed). Notifications use each industry's words.
- First-time senders are offered the one-minute refresher.
- Found in review: the routing preview used a SQLite-only date function that would have failed on MySQL in production; the client's full name showed in the receiver's title and inbox before acceptance.
- 279 PHP tests in total (8 new).

### Sprint 15b part 2 — Answer-engine optimisation (AEO) pass
- One source of truth for answers (`Aeo`): six key facts and seven questions (how it works, price, value guarantee, taken cities, referral fees by industry, verification, client privacy), used for visible FAQ sections, FAQPage structured data and llms.txt so they always agree.
- llms.txt rewritten for the 46-industry platform (the old summary still described a broker-only product) with Key facts and Answers sections and only public URLs.
- Home and reserve pages show the FAQ and carry FAQPage, Organization, WebSite and BreadcrumbList structured data; share pages get breadcrumbs, canonical URLs and the personal card image.
- Sitemap: the reserve page and founding members' share pages, only for members who agreed to be shown.
- Automated AEO check in the test suite: every public page needs a real description, a canonical URL and structured data; the visible FAQ must match the FAQ structured data; llms.txt must list only public pages; private pages must be noindex.
- Found in review: breadcrumbs were passed in the wrong shape (they would have produced broken structured data), and the llms.txt summary showed a stray backslash before "$10".
- 271 PHP tests in total (6 new).

### Sprint 15b part 1 — Training editor, team view, badge, certificate, refresher and reminders
- Admin → Industries → Training: edit lessons (text, minutes, video link, transcript) and quiz questions (options, right answer, explanation), pass mark, and "material change: ask everyone to re-train". Checks: every question needs an explanation, the right answer must be an option, and every video needs a transcript. Each save is a new version; completion per group (seat holders passed) shown on the same page.
- Team page: each member's training status, a one-tap "Remind" for leaders, and a "Network trained" badge once everyone has passed. Profile strength gains "Everyone on the team passes the network training" (+10; logo and teammate rebalanced so the total stays 100).
- Completion certificate (PDF, landscape) for members who passed, to show their brokerage or carrier.
- One-minute refresher (the industry's consent, deadline, update and fee rules in its own words), recorded when seen; it opens before a member's first referral in Sprint 16.
- Smart reminders 3 and 7 days after a member's first application if training is unfinished (once each, non-urgent so they respect quiet hours, stopped once passed).
- 265 PHP tests in total (4 new).

### Sprint 15a — Network training and the training gate
- Training per industry, written in its own words: five bite-size lessons (how the network works, consent, deadlines, agreements and money, keeping your seat) and a five-question quiz. Tier B lessons and questions cover the no-fee rule; video and transcript slots are ready.
- Members (Portal → Training): progress saves per lesson; the quiz needs 80%; a wrong answer explains why; retakes ask only the missed questions. Answers never reach the browser.
- The training gate: when a group requires training, members who haven't passed can't send or receive new referrals once the grace period (default 14 days) ends. Work in progress always continues, and new referrals go to the backup team meanwhile.
- Group owners switch it on or off from their group overview; switching on starts a new grace period and tells every seat holder. The platform locks it on for Tier B industries (owners can't switch it off there).
- Material changes: raising a training's minimum version asks members to re-train.
- "Complete your network training" joins the onboarding checklist; Training added to the portal menu.
- Fixed in review: on a fresh install, Tier B industries were created after the migration that locks their training, so they weren't locked; the catalogue now locks them on creation.
- 261 PHP tests in total (6 new).

### Sprint 14c — Branded share images on the server
- "We claimed Houston" cards are now rendered on the server with librsvg and the Inter brand font, in link-preview (1200×630), square and story sizes, from one design, so social previews, downloads and the share page always match. The headline auto-fits long place names.
- Rendered once in the background when a reservation is confirmed and stored on the public disk (CDN-ready, cached for a year); rendered on demand if missing; the brand image is the fallback, so a shared link never looks broken.
- Link previews on LinkedIn, Facebook, X, WhatsApp and iMessage show the member's own card (Open Graph image with dimensions, large Twitter card).
- Thank-you email after confirming: the share link, a ready-to-post caption and the card attached for forwarding to clients.
- "Post on LinkedIn" copies a pre-written caption (LinkedIn doesn't accept pre-filled text) and opens LinkedIn's share dialog.
- Production image and CI include librsvg and the Inter font; CI renders real cards in the tests.
- Found in review: ImageMagick's built-in SVG renderer dropped gradients, transparency and the arc, so rendering uses librsvg directly; the preview image URL was doubled (http://…http://…), which networks would have rejected.
- 255 PHP tests in total (4 new).

### Sprint 14b — Live map, share cards and invite-to-move-up
- Live reservations map on `/reserve` (switch by industry) and a state race leaderboard of the busiest states.
- Share cards: "We claimed Houston" in link-preview (1200×630), square (1080×1080) and story (1080×1920) sizes, drawn in the browser and downloaded as PNG; LinkedIn, Facebook and X share links and a copyable link on the confirmation page. (Social networks don't accept SVG link previews, so shared links use a custom title and description with the brand image.)
- Each founding member's share page (`/reserve/c/…`) previews their reservation and doubles as their invite link: reservations made through it are credited to them.
- Move up by inviting: every invited pro who claims a reservation and gets a license verified adds to the inviter's waitlist ranking (up to +20); rankings refresh automatically when the license is verified.
- Fixed in review: switched-off states or cities (e.g. Puerto Rico at launch) could still take reservations and seats; every path (apply, invite, reserve) now refuses them. Also guarded the confirmation page for server-side rendering.
- 251 PHP tests in total (5 new).

### Sprint 14a — Reserve your city
- Public "Reserve your city" page (`/reserve`): launch countdown (Settings `prelaunch.launch_at`), live counters (reservations, cities, states), founding member wall, and a two-minute reservation with no card: industry, city (with instant availability), name, business and email. A honeypot stops bots.
- Double opt-in: the reservation counts once the email link is clicked; then the pro creates an account or signs in (brought straight back) and claims it, which files a founding application in the industry's launch group and renames their team to the business name. The license is collected and verified before launch.
- A confirmed reservation holds its territory; "Reserve anyway" lets later pros back it up or join the waitlist. The wall shows business names or first names only, and only for people who agreed.
- Everything sits behind the pre-launch module switch; while it's on, "Claim your city" in the site header goes to the reservation page.
- Also: a test for refusing seat offers that would take a company over its cap (owed from Sprint 13); visual check of the reserve page and company dashboard.
- Fixed in review: a confirmed reservation didn't make the city show as taken (the seat only exists once claimed).
- 246 PHP tests in total (5 new).

### Sprint 13 — Companies
- Companies (Portal → Company): create one, and your team becomes its first branch. The company admin sees every branch and city leader, every seat (group, branch, trial end, status), branches waiting for seats, and the company's private network.
- Who pays: per seat, the company centrally or the city team, switchable by the company admin only (billing uses it in Sprint 22). Payment problems on company-paid seats also notify the company admin.
- Add branches in bulk: invite city leaders by email (14 days), optionally offering each a seat in a group and city at the same time. They join from the invitation page with the invited email only.
- Company cap enforced: approving, accepting an invitation or claiming an offer can't take a company over its share of a state's seats in a group (default 25%); the team becomes backup or waitlisted instead. A company can always hold at least one seat per state.
- Cap warning in the applications queue ("would hold 3 of 9 seats in this state, 33%, limit 25%"), company badge on branch profiles ("Part of SunPath Solar, 7 cities"), and private networks linked to the owning company.
- Fixed in review: in small states (few counties or cities) the cap blocked a company's very first seat.
- 241 PHP tests in total (6 new).

### Sprint 12c — Guided onboarding, profile strength and nudges
- Portal home walks new members from sign-up to first seat in 7 linked steps (email, mobile, two-step sign-in, team profile, license, apply, first seat) with "Next:" pointing at the next one.
- Profile strength out of 100 (team name, logo, about, areas served, website or phone, social link, verified license, a teammate), shown with what's missing and the points each adds. It now feeds waitlist ranking with licenses until the trust score (Sprint 34).
- Find your network (Portal → Groups): every public network with price, trial, founding-seat and invite-only badges, search, and "Apply" in the right words (city, county, metro area or state). Private networks are never listed.
- Profile preview: the team's public profile as others will see it (logo, about, verified licenses, founding member, seats), marked as a preview until public profiles go live (Sprint 26).
- Onboarding nudges: a reminder 2 and 7 days after sign-up to members who haven't applied for a seat (once each; never staff).
- 235 PHP tests in total (5 new).

### Sprint 12b — Licenses and verification
- Licenses (Portal → Profile and licenses): leaders and assistants add a license per industry and state with number, expiry, name on the license and an optional copy (PDF or photo, kept on private storage). The number is checked against the state's format when one is configured.
- License queue (Admin → License queue, `licenses.verify`): pending, verified, rejected and expired; "Check on the state's site" using the licensing lookup links; the document opens through a link that expires in 15 minutes; a warning when another team uses the same number in the same state. Rejecting needs a note the team sees; every decision is audited and the team is told by email and in-app.
- Expiry: reminders 30 and 7 days before (once each), then the license is marked expired and the team told (daily job).
- Waitlist ranking now uses licenses: verified licenses rank highest, pending ones next; scores update when a license is verified, rejected or expires.
- 230 PHP tests in total (5 new).

### Sprint 12a — Team profiles and members
- Team profile (Portal → Team): name, logo, about, areas served, website, phone, founding year and social links (LinkedIn, Facebook, Instagram, YouTube, X).
- Members with roles: leader, assistant (edits the profile) and member. Every new pro starts as the leader of a team of one, created the first time they need it.
- Invitations by email (14 days): the invited person sees the team before signing in, comes back after signing in or creating an account, and can only accept with the invited email. Leaders can cancel invitations and remove members.
- Fixed in review: a new pro inviting someone before ever opening the Team page was refused; their team is now created on first use from any screen.
- 225 PHP tests in total (4 new).

### Sprint 11b — Seat map, invitations and real demand numbers
- Seat map for owners and staff (Admin → Groups → a group → Seats → Seat map, or the owner overview): every territory as held, backup only, waitlisted or open, with counts, hover details, labels and a list view.
- Invitations (bulk seat seeding): owners and staff invite pros to specific territories, one or many at once, by email; invitations last 14 days and are how invite-only groups get members. The public invitation page shows the offer before signing in, and returns the pro there after signing in or creating an account. Accepting runs through the normal seat rules (seat, backup or waitlist) and must be from the invited email. Every invitation is in the seat's history.
- Overflow demand now shows real waitlisted teams and the share of the 100 largest metro areas with a seat holder.
- Scheduled pricing and rule changes now notify every seat holder in the group 30 days ahead, not just owners.
- Visual check of the applications queue, Seats tab with history, seat map and apply page; the map was made clearer (bigger dots, grid, labels) and an out-of-date hint removed.
- 221 PHP tests in total (5 new).

### Sprint 11a part 2 — Seats, applications and the automated seat lifecycle
- Seats: one per territory per group (city, county, metro or state, found from the team's city), with a holder, one backup and a waitlist. Teams (minimal until onboarding in Sprint 12) apply from the portal; the license number is required where the industry needs one and checked against the state's format.
- Applications queue for group owners and staff: approve (the team gets the seat on its free trial, becomes backup, or joins the waitlist, shown before approving) or decline with a reason the team sees. Open groups can auto-approve.
- Automated non-payment lifecycle (agreed policy): failed payment → 7 days' grace → inactive (new referrals go to the backup; not charged) → released on day 30 (founding price lost). Paying before release reactivates instantly. Grace, release and claim-window lengths are group rules.
- Seat offers: a released seat goes to the backup first, then the waitlist in rank order, each with 72 hours to claim; unclaimed or declined offers pass on automatically (checked hourly). When the backup takes the seat, the top waitlisted team becomes the new backup.
- Notifications at every stage, by email and in-app: the team (decisions, payment problems, inactive, released, offers), the group's owners and the platform owners (every application, claim, grace, inactive, release and offer).
- Seat history: every application, claim, backup, waitlist, payment, inactive, release and offer event, shown per seat in Admin → Groups → Seats.
- Group admin now shows real seat counts in health and "who this change affects". Billing (Sprint 22) calls the payment hooks.
- 216 PHP tests in total (9 new).

### Sprint 11a part 1 — $10 pricing and bulk pricing
- Agreed launch pricing as the default: $10 per city per group per month; founding members $10, locked while they hold the seat; multi-city discounts off by default.
- The 46 launch groups move from the $79 sample price to $10 (only groups still on the untouched sample price; any price an admin set is kept).
- Bulk pricing: select groups in Admin → Groups and set pricing for all of them at once, now or on a date (members told 30 days ahead). Tier C groups always keep the value guarantee off; an invalid change leaves every group untouched.
- PRD and sprint breakdown updated with the pricing decisions, the non-payment policy (7 days' grace, inactive and not charged, released on day 30, founding price lost on release) and who is notified at each stage.
- 207 PHP tests in total (5 new).

### Sprint 10b — Group overrides, private networks and overflow demand
- Per-group overrides: a group can replace its industry's referral form, pipeline or agreement (Admin → Groups → a group → Overrides), using the same editors as industries, with versions and "Use the industry's version". Resolution: group → industry → family default.
- Group agreements need their own super-admin approval; until then the group's members keep signing the industry's approved agreement, never a draft. The agreement screen says which version members sign.
- Private networks: a company's own network for passing clients between its branches (invite only, an owner from the start, never listed in the directory or public pages).
- Overflow demand (Admin → Groups → Overflow demand): every industry's groups, and "Open next group" by US Census region (Northeast, Midwest, South, West) or as a second national network. The new group copies rules, pricing, form and pipeline from the launch group; a customised agreement comes as an unapproved draft. One group per region per industry. Waitlist and metro-fill numbers appear once seats exist (Sprint 11).
- Group-level message wording moves to Sprint 16, where messages are sent for a specific group's referrals.
- 202 PHP tests in total (6 new).

### Sprint 10a — Group admin, owners and scheduled changes
- Admin → Groups → a group: details (name, description, photo, draft/live/closed, open or invite-only), pricing (seat and founding price, trial, multi-city discounts, annual months free, value guarantee) and rules (accept and first-contact hours, update days, seat challenge, company cap, waitlist ranking).
- Compliance locks: the value guarantee can't be switched on in Tier C; a group can only go live once its industry is live; founding price can't exceed the seat price; bigger seat counts get equal or bigger discounts.
- Member preview, "who this change affects" (fills in once seats exist in Sprint 11) and projected revenue beside the pricing editor.
- Scheduled changes: pricing or rules can take effect on a future date; owners are told 30 days ahead (seat holders join the notice in Sprint 11); applied automatically on the day by a daily job; cancellable. Every change is audited with before and after values.
- Group owners: add by email and remove; owners get their own group overview (health, rules, upcoming changes) and can never change pricing.
- Health card (owners, seats, referrals this month, average accept time) with placeholders until seats and referrals exist.
- 196 PHP tests in total (8 new).

### Sprint 9b — Launch groups, tier counsel packs and licensing starter data
- One launch group per industry (46), with the agreed names ("Residential Agent Alliance", "Solar Installers Network"…), description, default rules (24-hour accept and first contact, 7-day updates, seat challenge after 60 days below trust 70, 25% company cap, waitlist by trust) and sample pricing ($79 seat, $59 founding, 3-month trial, 2 months free annually, multi-city discounts; value guarantee off in Tier C). Created once and never overwritten.
- Admin → Groups and seats lists every group with pricing and rules (editing, owners and seats arrive in Sprint 10). The readiness board's Group column now shows each launch group.
- Tier counsel packs: one PDF per tier (A, B, C) with every industry's agreement, plain-English summary, state addenda and messages, for review in one sitting (Tier A, 30 industries: about 3 seconds).
- Licensing starter data for real estate, commercial real estate, land, ranch and farm, property management, mortgage (NMLS), insurance and Medicare: each state's likely licensing body and a national lookup link, marked "needs review". Starter rows never count as coverage until an admin saves them; existing rows are never touched.
- Fixed in review: the tier pack used the tier inside a closure without capturing it.
- 188 PHP tests in total (7 new).

### Sprint 9a — Launch catalogue
- All 46 launch industries (30 Tier A, 12 Tier B, 4 Tier C) with names, families, tiers, territories, icons, terminology, descriptions and licensing, from `php artisan t2t:catalogue:sync` (also run by the database seeder).
- Safe to re-run: the sync remembers what it last wrote, so values an admin changed are always kept, while catalogue improvements reach values nobody touched.
- Industry-specific details on top of the family defaults: 18 industries get extra referral questions (solar power bill and roof type, mortgage loan purpose and credit range, Medicare plan interest, and more) and 9 get their own stage names (solar "Site survey", mortgage "Pre-qualified"). Every seeded form and pipeline must pass the builder's own checks, so a bad one can never be seeded.
- Launch readiness board (Admin → Industries → Launch readiness): every industry's terms, agreement approval, licensing coverage, compliance sign-off and group, with "ready to go live" and filters. The admin dashboard shows "x of 46 industries ready".
- Admin message labels now use each industry's words ("Your introduction was accepted" in Tier B).
- 181 PHP tests in total (7 new).

### Sprint 8b part 2 — Industry messages and terminology
- Terminology completed: each industry now names a referral and a fee as well as its pros and clients. Defaults follow the tier: Tier B and C industries say "introduction" instead of "referral". Live preview in the industry form.
- Every message can use the industry's own words: `{pro}`, `{pros}`, `{client_term}`, `{clients_term}`, `{referral_term}` and `{fee_term}` are filled in automatically (`{client}` stays the client's name). Platform wording now uses them, so "New referral" becomes "New introduction" in mortgage lending.
- Industry message wording: Admin → Industries → Messages lists every notification, marks the ones this industry has customised, and edits email, text and in-app wording with preview in the industry's terms, versions and restore. "Use platform wording" returns to inheriting.
- Wording resolves industry → platform → default; industry and platform versions are kept separately.
- The counsel review pack now includes every message members and clients receive, as they read it, with its source (industry, platform or default) and the terms in use.
- 174 PHP tests in total (8 new).

### Sprint 8b part 1 — Referral agreements
- Agreement templates per industry (kind "agreement" in the industry template engine), with versions and reset to the default wording.
- Defaults by tier: Tier A referral fee agreement (parties and licenses, client, fee, protection period, fee paid business to business, governing law, signatures); Tier B reciprocal introduction agreement (no fee, consent, reciprocity credits); Tier C no agreement, only client consent.
- Editor: required clauses locked; optional clause library (protection period, confidentiality, mediation, non-solicitation, cancellation) switched on or off; custom clauses; reorder; merge-field picker; live preview with sample data in the industry's own words.
- Compliance enforced on save: Tier B and C cannot contain fee clauses, fee merge fields or wording describing a referral payment; required clauses can't be removed; unknown merge fields are rejected.
- Approval gate: every saved version waits for a super admin's approval, recorded with the reviewing attorney and a note. Members only ever sign the newest approved version; drafts never reach them.
- State addenda: extra wording per state, added automatically when the receiving team is in that state.
- Plain-English summary shown to both parties before signing; if the fee wording has been edited, the summary quotes it rather than paraphrasing.
- Compare any two versions clause by clause with word-level changes highlighted.
- PDF preview (watermarked sample) and a counsel review pack PDF: summary, wording, all state addenda, version and approval history. Every save, approval, addendum and pack download is audited.
- 166 PHP tests in total (12 new).

### Sprint 8a — Referral forms and pipelines
- Default referral form and pipeline for each of the eight industry families: a shared core (client, mobile, email, timeline, notes) plus family questions (price range for property, budget and home ownership for home services, coverage needs for insurance and financial, care type for care, and more).
- Referral form builder (Admin → Industries → Referral form): questions with eight field types, required, sensitive (never on public pages), choices, and roles (estimated value, timeline); reorder, add, remove; live preview at phone or desktop size in the industry's own words.
- Pipeline editor with a board preview: open stages plus exactly one Won and one Lost stage (they drive closing reports and the trust score).
- Inheritance: industries use their family default until customised; "Use family default" resets; every save is a version. Groups can override in Sprint 10.
- Checks before saving: errors block (missing client name or mobile, duplicate keys, too few options, bad pipelines); warnings must be confirmed (no estimated-value or timeline field, contact details not marked sensitive). Legal and care forms deliberately carry no estimated value.
- Saved forms become validation rules for sending referrals (Sprint 16). Only known field properties are stored.
- 154 PHP tests in total (15 new).

### Sprint 7b — Industry engine (part 1)
- Industries: name, family (8), terminology (what a pro and a client are called), icon, description, territory unit (city, county, metro or state) and whether a license is required.
- Compliance tiers as one rule set in code (`Tier`): A open, B restricted, C directory only, deciding member referral fees, referral routing, consumer requests, the value guarantee, disclosures and whether a platform fee can ever exist.
- Compliance gate: an industry can only go live after a super admin records approval with a sign-off note. Changing the tier removes the approval, takes the industry offline and switches off any platform fee.
- Platform referral fee per industry (and later per group): none, percentage or flat, charged at acceptance or closing. Locked platform-wide until a super admin unlocks it with a record of the licenses and fund routing in place; never available for Tier B or C; locking again switches every fee off.
- Licensing per state: required or not, issuing body, license-number format (validated), public lookup page, notes. Coverage map in the builder shows configured and missing states.
- Licensing CSV export and import for counsel's state-by-state review (one industry or all); bad rows are skipped and reported.
- Territory preview: how many seats each territory choice creates nationwide before committing.
- Admin → Industries list with tier, territory, coverage and status; every change audited.
- 139 PHP tests in total (8 new).

### Sprint 7a — Locations
- US locations loaded: 51 states and DC (Puerto Rico loaded but switched off), 3,220 counties with FIPS codes, 29,738 cities and towns with county, coordinates and population. Sources and licences in `database/data/us/SOURCES.md` (Census via us-atlas, kelvins/US-Cities-Database, GeoNames population with attribution).
- `php artisan t2t:locations:import` is safe to re-run: names, coordinates and population refresh, while admin decisions (switched off, corrected county, aliases) are kept. Runs in the database seeder.
- `php artisan t2t:locations:import-metros` loads Census metro and micro areas (CBSAs) and their counties from the official delineation file.
- Fast type-ahead (`/locations/cities`): prefix match on names and aliases, largest places first; "St. George", "Saint George", "Ft Worth" and "Fort Worth" all match. Switched-off places never appear.
- Admin → Locations: switch states and cities on or off for seats, correct a city's county, add aliases ("H-Town"), merge duplicates (the duplicate's name keeps working as an alias); every change audited.
- Reusable, accessible `CityPicker` (combobox with arrow keys).
- CI: Lighthouse now runs only when public-facing code changes, saving Actions minutes on back-end work.
- 131 PHP tests in total (10 new), including a full import of the real dataset.

### Sprint 6b — Search, CDN, load testing and performance budgets
- Search in the command palette (Ctrl/⌘ K, portal and admin) as you type: settings and admin screens by keyword, and people by name or email for staff who manage them. Every source checks permissions; members never see admin results. Meilisearch in Docker and production (typo-tolerant), database search in tests; search health on `/health` and `/status`.
- Domains register their own search sources, so teams, cities and referrals plug in with their sprints.
- CDN: public pages are cacheable at the edge for signed-out visitors (5 minutes, served stale while refreshing) with no cookies; signed-in pages are never cached. Admin → System → CDN connects Cloudflare, and changed public pages are purged automatically.
- k6 load tests (`loadtest/`): public visitors (1,000 users by default) and signed-in members (300), with pass criteria. Smoke run on a 1-core sandbox: 7,575 requests from 200 users, 0 errors, median 220 ms.
- Lighthouse budgets in CI on home, login and status: performance 90+, accessibility 95+, best practices 90+, key SEO checks, server response under 600 ms. Locally: performance 96–97, accessibility 96–100, best practices 100.
- Fixed in review: session cookies were still set on cacheable pages (added after route middleware), which would stop a CDN caching them; edge caching now runs outermost.
- 121 PHP tests in total (6 new).

### Sprint 6a — Runtime and observability
- Laravel Octane on FrankenPHP (worker mode keeps the app in memory). Production image: multi-stage, non-root, opcache tuned, health-checked; separate targets for the app and server-side rendering; `compose.prod.yaml` runs web, Horizon, scheduler, SSR, MySQL and Redis. CI builds the production image whenever Docker files change.
- Octane safety: the settings store is now request-scoped, so one request's settings can never leak into the next (verified under Octane workers: maintenance on and off took effect on the very next request).
- Redis queues with Horizon at `/horizon`, for super admins with two-step sign-in only; long queue waits email the support address.
- `/health` for uptime monitors (database, cache, queue, storage; 200 or 503) and a public `/status` page with an optional incident message.
- Request IDs on every response (`X-Request-Id`, valid incoming IDs kept), added to every log line and error report, and shown on error pages as a reference for support.
- Error tracking with Sentry (set `SENTRY_LARAVEL_DSN`): no personal data, the member identified only by their public ID.
- Structured JSON logs for production and a slow-query log (over 500 ms, configurable).
- N+1 watchdog: key pages have query budgets in the test suite.
- Fixed in review: the super-admin shortcut could open the queue dashboard without two-step sign-in.
- 115 PHP tests in total (9 new).

### Sprint 5c — Payments, storage, AI, modules and launch tools
- Admin → System → Overview: one card per provider (email, text, payments, storage, AI) with its last check and live health; **Test everything** checks all providers in one click and remembers the results.
- Payments: Stripe keys and webhook signing secret (encrypted), "Test connection" shows the account name and test/live mode; signed webhook endpoint `/webhooks/stripe` stores each event once (retries are harmless) for billing in Sprint 22.
- Storage: this server, or any S3-compatible service (AWS S3, Cloudflare R2, DigitalOcean Spaces, Backblaze B2). Private files open only through signed links that expire; the storage test writes, reads and deletes a file.
- AI: Anthropic provider with model, prices per million tokens and a monthly spend cap; usage metered per month; "Test connection" shows the reply, tokens and cost.
- Modules: switch push, consumer requests, pre-launch reservations, community, events, cross-industry introductions, partner directory and AI on or off without a deploy; switched-off modules are hidden and their routes return 404.
- Maintenance mode: members see the branded "We'll be right back" page; staff can still sign in and webhooks keep arriving.
- Settings export and import: non-secret settings only, to copy staging to production; imports ignore unknown keys and never touch secrets.
- 106 PHP tests in total (9 new).

### Sprint 5b — Notification framework
- Notification catalogue: 11 types in four groups (referrals, network, billing, account and security), each with default channels (email, text, in-app, push), urgency and whether members can turn it off. One `Notifier` sends everything.
- Member settings: channel grid per type ("Urgent" and "Always on" labelled), quiet hours in the member's own time zone (urgent items still come through), and an optional daily summary at 7:00.
- Smart bundling: non-urgent emails that arrive within 10 minutes are sent as one ("3 updates on your referrals"); held items go out when quiet hours end.
- "Why am I getting this?" link in every email, opening that notification's own setting.
- Notification centre: real bell with unread count, latest five, mark read and mark all read; full page with All/Unread.
- Browser push (standard Web Push with VAPID keys, no third-party service), service worker, expired subscriptions removed automatically.
- Texting compliance: STOP-type replies opt a number out of every text (logged as "suppressed" in the delivery log), START opts back in, HELP gets an answer; inbound webhook verified with Twilio's signature.
- Admin → Templates: edit email, text and in-app wording with merge fields and live preview; every save is a new version; restore any version or reset to default; text length limit; all audited.
- Seeded wording for trial ending and "free month credited" for billing in Sprint 22.
- Fixed in review: restoring a template version could leave no version active; now written directly to the database.
- 97 PHP tests in total (16 new).

### Sprint 2c part 3 — Admin pricing, pre-launch and brand kit (prototype)
- Admin → Groups and pricing: seat price, founding price, trial length, multi-city discounts, annual months free, value guarantee (forced off in Tier C), company cap, seat-challenge rules, waitlist ranking, locked platform-fee mode, member preview and projected revenue.
- Admin → Overflow demand: waitlisted teams and metro fill per network, "ready for a second group" flags, and "Open next group" (region, name, inherits rules, offers seats to waitlisted teams).
- Pre-launch "Reserve your city": launch countdown, two-minute reservation, founding price and badge, invite-to-move-up, share card on success, live map and state race.
- Brand kit: eight custom family emblems, all 46 industry tiles, share-card generator (fits long city names), motion principles, photography and illustration direction; written guide in docs/design/brand-kit.md.
- All screens checked at 375 px with no horizontal scroll.

### Sprint 2c part 2 — Member screens (prototype)
- Network page (Solar Installers Network): stats, search, list or map, "Send referral" on every installer, reserved and open cities, network rules (deadlines, seat challenge, company cap) and top installers.
- Team profile: verified-license and founding-member badges, client and peer ratings, response time, update rate, 6-month report card, verified-only reviews, "Refer to me" code.
- Claim flow: "My team" or "A company with several cities"; industry and cities with held/reserved/open status; per-seat payer and city-leader invite for companies; license check; confirmation with trial end dates and founding price.
- Company dashboard: seats by city with city leader, payer, trial end, referrals and "quiet month" status; state caps; private-network offer.
- Billing: seats with trial dates and free-month credits, next invoice, annual switch, invoices.
- All five screens checked at 375 px with no horizontal scroll.

### Sprint 2c part 1 — Multi-industry public design (prototype)
- Industry catalogue for the 46 launch industries: families, compliance tiers, territories and terminology (agent, installer, advisor…).
- Brand kit start: industry icon tiles with family accents and the t2t relay corner (placeholder for the custom icon family).
- National map: every metro's seat (claimed, reserved by a founding member, open) per industry, filling in on load.
- New Home: industry picker with search, live counters, map with industry switcher and most-claimed states, the 46 industries by family, a no-signup "send a referral" demo, value guarantee and "seats are earned".
- Pricing: per-seat pricing, 3-month trial, "no referrals, no charge", multi-city and annual savings, company plan and a live calculator.
- Industry hub, industry × state (Solar in Texas) and city page (Solar in Austin) with seat holder, ratings, city report card and request form.
- Checked at 375 px (no horizontal scroll) and desktop, light and dark. Published to the prototype link.

### Sprint 5a — Settings, providers and delivery log
- Platform settings store: admin-edited, cached, secrets encrypted at rest and shown masked (last four characters only); blank secret fields keep the saved value.
- Admin → System: General (company and support details), Email (log, SMTP, Amazon SES, Postmark, Mailgun; from name and address) and Text messages (log, Twilio number or Messaging Service). Changes apply on the next request, with no deploy, and are audited without revealing secrets.
- "Send test" for email and SMS showing the provider's own error when one is refused.
- Delivery log: every email and text with provider, status and error; Twilio delivery receipts update status via signed webhooks (X-Twilio-Signature verified).
- Live provider health (healthy, some failures, failing, idle) from the last hour of sends, on the System screen and the delivery log.
- Phone verification: "Text not arriving? Email me the code instead" appears after 30 seconds.
- Settings fall back to environment defaults when no database is reachable (CI install step, fresh installs).
- 82 PHP tests in total (12 new).

### Sprint 4b — Roles, staff and audit log
- Roles (super admin, staff, member) and an admin permission catalogue of 17 permissions in five areas, kept in sync on every deploy; super admins pass every check; new members get the member role.
- Admin area at `/admin` for staff and super admins only, and only with two-step sign-in on (staff without it are sent to set it up). Navigation shows only built screens each person may open.
- Staff management: invite by email with chosen permissions (set-password link, email verified on first password), edit permissions, deactivate and reactivate; nobody can change their own access, and only super admins can change super admins.
- `php artisan t2t:super-admin email` bootstraps the first super admin.
- Audit log (7-year retention): sign-ins, failed attempts, lockouts, password resets, email verification, two-step and passkey changes, account changes with before and after values (never secrets), and admin actions, each with IP and device. Filter by person, type and dates; CSV export (itself audited).
- New-device alerts by email with a “This wasn’t me” link (signed, 7 days) that ends every session, removes devices and passkeys, and sends a password reset.
- Admin dashboard with member, staff and sign-in counts.
- 70 PHP tests in total.

### Sprint 4a — Accounts and sign-in
- Sign-up with first and last name, work email, US mobile (normalised to E.164) and a 12+ character password checked against known breaches; terms and SMS consent.
- Sign-in: password with lockout after 5 failures, passkeys (Face ID, Touch ID, Windows Hello, security keys; autofill-ready), and one-tap email sign-in links (single-use, 15 minutes).
- Email verification; mobile verification by 6-digit SMS code (hashed, 10-minute expiry, 5 attempts, 3 sends per 10 minutes, change number). SMS goes through an `SmsSender` interface (log driver now, Twilio in Sprint 5).
- Two-step sign-in with an authenticator app: QR setup, confirmation, recovery codes, and “don’t ask again on this device for 30 days”.
- Security settings (behind password confirmation): passkeys, two-step sign-in, password change, signed-in devices with remove and “sign out of all other devices”.
- Protected portal at `/app` (verified email and mobile, active account) with a first-run setup checklist.
- Users keyed by ULID publicly; Identity domain (`app/Domains/Identity`); ADR 0006.
- 52 PHP tests (registration, lockout, phone codes, sign-in links, two-step and trusted devices, device isolation, passkey options, noindex) and 10 component tests.

### Sprint 3b — Design system in the app
- Tailwind v4 theme generated from `design/tokens.json` (`npm run tokens`); light, dark and match-device modes with no flash on load; CI fails if the theme drifts from the tokens.
- Components on the generated theme: Logo, Button (variants, sizes, loading, asChild), Card, Field with accessible label/hint/error wiring, Input, Select, Textarea, Badge, TempBadge, Avatar, TrustRing, Kpi, Countdown, Segmented (arrow-key radio group).
- Primitives on Radix, restyled with tokens: Dialog (bottom sheet on phones), Popover, Dropdown menu, Tooltip, Toasts (Sonner), Command palette (cmdk).
- Layouts: public site (skip link, responsive nav, footer), portal (sidebar, owner section, Ctrl/⌘ K palette, notifications, theme menu, mobile bottom tabs), admin (distinct navy sidebar).
- Branded, noindex error pages for 403, 404, 419, 500 and 503.
- Home page rebuilt on the public layout (full design arrives in Sprint 36).
- Storybook 10 with light/dark switcher and accessibility addon (`npm run storybook`).
- Component tests (Vitest, Testing Library) with axe accessibility checks on every component; run in CI quick checks.

### Sprint 3a — Application foundation
- Laravel 13.40 on PHP 8.4 with React 19, Inertia 3 server-side rendering, TypeScript (strict) and Tailwind CSS v4; self-hosted variable Inter with preload and metric-matched fallbacks.
- SEO/AEO foundation (`app/Domains/Seo`): `SeoData` rendered server-side into title, description, canonical, robots, Open Graph and JSON-LD; schema builders (Organization, WebSite, BreadcrumbList, FAQPage, Article); generated robots.txt with AI-crawler rules, sitemap index and per-domain sitemaps, llms.txt, IndexNow key file and background IndexNow notifications on URL changes; canonical-URL redirects; noindex for private areas and all non-production environments.
- Security baseline: nonce-based Content Security Policy, HSTS in production, frame, content-type, referrer and permissions headers; `/up` health check; strict Eloquent mode outside production.
- Modular monolith structure (`app/Domains`) with architecture tests; ADRs 0001–0005.
- Docker Compose development environment (PHP 8.4, MySQL 8.4, Redis, Mailpit, Vite).
- Quality: Pint, Larastan level 8, Pest (20 tests), ESLint, Prettier, TypeScript; pre-commit hook; GitHub Actions per the agreed minutes rules; weekly grouped Dependabot updates.
- Laravel Pennant (feature flags), Sentry hook (enabled by DSN), Telescope and Debugbar registered in local only.

### Sprint 3a — Application foundation
- Laravel 13.40 on PHP 8.4 with React 19, Inertia 3 server-side rendering, TypeScript (strict) and Tailwind CSS v4; self-hosted variable Inter with preload and metric-matched fallbacks.
- SEO/AEO foundation (`app/Domains/Seo`): `SeoData` rendered server-side into title, description, canonical, robots, Open Graph and JSON-LD; schema builders (Organization, WebSite, BreadcrumbList, FAQPage, Article); generated robots.txt with AI-crawler rules, sitemap index and per-domain sitemaps, llms.txt, IndexNow key file and background IndexNow notifications on URL changes; canonical-URL redirects; noindex for private areas and all non-production environments.
- Security baseline: nonce-based Content Security Policy, HSTS in production, frame, content-type, referrer and permissions headers; `/up` health check; strict Eloquent mode outside production.
- Modular monolith structure (`app/Domains`) with architecture tests; ADRs 0001–0005.
- Docker Compose development environment (PHP 8.4, MySQL 8.4, Redis, Mailpit, Vite).
- Quality: Pint, Larastan level 8, Pest (20 tests), ESLint, Prettier, TypeScript; pre-commit hook; GitHub Actions per the agreed minutes rules; weekly grouped Dependabot updates.
- Laravel Pennant (feature flags), Sentry hook (enabled by DSN), Telescope and Debugbar registered in local only.

### Sprint 1 — Brand, design system and user flows
- Brand identity: t2t lettermark (the "2" is an arrow from Relay Cobalt to Handoff Orange), horizontal, stacked, mono and on-dark logos with outlined lettering.
- Icons: app icon, PWA and maskable icons, Apple touch icon, favicon set (SVG, ICO, PNG).
- Social: link-preview image (1200 × 630) and profile avatar.
- Brand guide: naming, logo rules, colour with contrast checks, the relay rule (sender cobalt, receiver orange), lead-temperature colours, typography, imagery, voice and tone.
- Design tokens (`design/tokens.json`): colour scales, light and dark themes, type, spacing, radius, shadow, motion, breakpoints, layout.
- Component inventory (42 components plus website-builder blocks), information architecture for the public site and every role, 10 core user flows, accessibility and motion principles.
- Repo foundation: README, CONTRIBUTING, CHANGELOG, editor and ignore settings, reproducible brand build script.
