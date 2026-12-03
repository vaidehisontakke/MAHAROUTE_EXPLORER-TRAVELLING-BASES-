# MahaRoute Explorer

A full-stack tourism recommendation web app for Maharashtra. Users pick a
**Source** and **Destination**, and the app shows tourist places, hotels,
restaurants and travel tips **mapped in the MySQL database only** — no
Google Maps or external routing/API is used anywhere.

Built with: HTML5, CSS3, vanilla JavaScript, PHP (PDO), MySQL — designed to
run on XAMPP with zero extra configuration.

---

## 1. Setup (XAMPP)

1. Copy the whole `MahaRouteExplorer` folder into your XAMPP `htdocs`
   directory, e.g. `C:\xampp\htdocs\MahaRouteExplorer`.
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Open **phpMyAdmin** (`http://localhost/phpmyadmin`).
4. Click **Import**, choose `database/maharoute_explorer.sql`, and click Go.
   This creates the `maharoute_explorer` database, all tables, and sample
   data (5 routes, 15 tourist places, hotels, restaurants, and a default
   admin account).
5. Visit `http://localhost/MahaRouteExplorer/index.php` in your browser.

That's it — no `.env` files, no Composer, no npm build step.

### Database credentials
`includes/db.php` uses the standard XAMPP defaults (`root` / no password).
If your MySQL setup is different, edit the 4 variables at the top of that
file.

---

## 2. Logins

**User account:** Register your own via `register.php`.

**Admin panel:** `admin/login.php`
- Username: `admin`
- Password: `admin123`

If the pre-built password hash ever fails to verify on your PHP build
(rare, but bcrypt hashes can be PHP-version sensitive), open
`admin/reset_admin_password.php` once in your browser to reset it, then
delete that file.

---

## 3. Try the core feature — dynamic Route Search

Go to **Search Routes** (or the homepage quick-search box) and pick ANY
Source + Destination from the dropdowns — every city in the project is
listed, not just a curated few. Try, for example:

| Source     | Destination  |
|------------|--------------|
| Mumbai     | Kolhapur     |
| Pune       | Nashik       |
| Ahmedabad  | Kolhapur     |
| Chennai    | Kolhapur     |
| Delhi      | Satara       |

**How it works — fully dynamic, zero hardcoded routes:** `search.php`
resolves your two cities, then runs the same shortest-path (Dijkstra)
algorithm as the Trip Planner over the `city_connections` road graph
(`includes/route_planner.php`) to calculate the complete path — e.g.
Mumbai → Pune → Satara → Kolhapur. It then looks up tourist places,
hotels, restaurants and essential services for **every city on that
calculated path** via `tourist_places.city_id` (and the matching
`city_id` on hotels/restaurants/essential_services) — not from a
hand-curated list. Add a brand-new city or road connection to the
database and every future search automatically uses it — no PHP changes
needed. See `includes/route_planner.php`'s `getRouteStopData()` /
`getRouteCategories()`, shared identically by `search.php` and
`plan_trip.php` so both features stay in sync.

The old `routes` table (manually curated Source→Destination→Place links)
still exists but is no longer required for places to appear — it's kept
only in case you want to build a "curated highlights" feature on top of
it later.

**Important:** when adding a place via **Admin Panel → Add Place**, the
**City** field is now required — that's what lets Route Search and Trip
Planner find it. (District is still a separate free-text field, used
only for display.)

---

## 4. Project structure

```
MahaRouteExplorer/
├── index.php, login.php, register.php, dashboard.php, search.php,
│   tourist_details.php, hotels.php, restaurants.php, reviews.php,
│   favorites.php, profile.php, logout.php, category.php, plan_trip.php
│
├── admin/
│   ├── login.php, logout.php, dashboard.php
│   ├── add_place.php, edit_place.php, delete_place.php
│   ├── manage_hotels.php        (Add + Edit + Delete Hotel, one screen)
│   ├── manage_restaurants.php   (Add + Edit + Delete Restaurant)
│   ├── manage_users.php, manage_reviews.php, reports.php
│   ├── reset_admin_password.php (one-time safety utility, delete after use)
│   └── _header.php / _footer.php (shared admin layout)
│
├── css/style.css        — full themed, responsive stylesheet
├── js/script.js         — nav toggle, favorites AJAX, star rating, validation
├── images/              — put your own photos here (see images/README.txt)
├── uploads/              — reserved for future admin image uploads
├── includes/
│   ├── db.php            — PDO connection
│   ├── header.php / footer.php — shared site layout
│   ├── auth.php          — session + login guards
│   ├── translator.php    — language engine (t(), localized(), lang switcher)
│   ├── lang/en.php, hi.php, mr.php — UI translation dictionaries
│   ├── route_planner.php — Trip Planner shortest-path (Dijkstra) engine
│   └── travel_tips.php   — static travel tips data
└── database/
    └── maharoute_explorer.sql
```

**Note on scope:** the 10 tourist categories (Forts, Temples, Beaches,
Hill Stations, Waterfalls, Wildlife, Caves, Museums, Lakes, Historical
Places) are served by a single dynamic `category.php?cat=...` page rather
than 10 separate files — same functionality, easier to maintain. Likewise,
Add/Edit/Delete for Hotels and Restaurants are combined into one
`manage_hotels.php` / `manage_restaurants.php` screen each in the admin
panel.

---

## 5. Adding more routes & places

Use the **Admin Panel** (`admin/add_place.php`) to add a new tourist place
and optionally link it to a Source → Destination route in the same form.
You can link one tourist place to multiple routes by adding rows directly
in the `routes` table (via phpMyAdmin) if needed — the schema supports a
place appearing on more than one route.

**Coverage:** every one of the 44 cities in the `cities` table now has at
least 1-2 tourist spots and a full set of essential services (Hospital,
Medical Store, ATM, Petrol Pump) — including all the far-flung state hub
cities that previously only worked as Trip Planner starting points (e.g.
Chennai, Kolkata, Jaipur, Amritsar, Golden Temple etc.). This means any
route search or Trip Planner query, no matter which two cities you pick,
will always have something to show at every stop along the way. The 33
newly-added cities' place names are English-only for now (no Hindi/Marathi
translation yet) — they automatically fall back to English when the site
is viewed in हिंदी/मराठी, same graceful behavior as any place without a
translation, nothing breaks.

---

## 6. New: Multi-language support (English / Hindi / Marathi)

The site now has a language switcher (top-right of the nav bar — EN / हिंदी / मराठी).
Your choice is remembered in the session as you browse.

- **UI chrome** (nav, buttons, headings, footer, forms) is fully translated via
  `includes/lang/en.php`, `hi.php`, `mr.php` and the `t('key')` helper in
  `includes/translator.php`.
- **Tourist place names & descriptions** have optional `_hi` / `_mr` columns
  (`place_name_hi`, `place_name_mr`, `description_hi`, `description_mr`) on
  `tourist_places`, already populated for all 15 sample places. The
  `localized($row, $field, $lang)` helper shows the translated text and
  automatically falls back to English if a translation is missing.
- Add/edit these translations per place from **Admin Panel → Manage Places**
  (optional fields — leave blank to fall back to English).
- **City, state and category names** (dropdowns, stop headers, category
  tiles/badges, footer links) are translated via a code-level lookup —
  `$GEO_TRANSLATIONS` / `$CATEGORY_TRANSLATIONS` and the
  `translateCityName()`, `translateStateName()`, `translateCategory()`
  helpers in `includes/translator.php`. Covers all 44 cities / 32 states
  and all 10 categories, always falling back to English if a name is ever
  missing. Business names (hotels, restaurants) are intentionally left
  untranslated, same as any proper noun.
- If you already imported an older copy of the database, just re-run
  `database/maharoute_explorer.sql` again — it starts with
  `DROP DATABASE IF EXISTS`, so it always rebuilds cleanly from scratch
  with no "duplicate column" or "table already exists" errors.

## 6a. Route Search destination — Maharashtra only

`search.php` and the homepage quick-search box now restrict the
**Destination** dropdown to Maharashtra's 11 cities (same rule the Trip
Planner already used) — the **Source** dropdown still lists every
location in the project so a trip can start from anywhere. Validated
server-side too: a tampered request with a non-Maharashtra destination is
rejected with a translated error.

## 6b. New: Explore by Place (State → District → specific Maharashtra place)

A third way to plan a route, alongside Route Search and Trip Planner —
**Explore by Place** (`explore_by_place.php`, linked in the nav bar):

1. **Pick a State first.** The Source District dropdown starts disabled;
   selecting a state instantly filters it to just that state's
   cities/districts — done entirely client-side (the full city list is
   embedded as JSON in the page, filtered with plain JavaScript, no page
   reload or AJAX call needed).
2. **Pick your destination from every tourist place in Maharashtra** —
   not just a city. This dropdown always shows the same full list (all 40
   Maharashtra tourist places) regardless of which state was chosen for
   the source.
3. Submitting resolves your chosen place's city, runs the same Dijkstra
   route calculation as the other two features
   (`includes/route_planner.php`), and shows the complete stop-by-stop
   itinerary — with your specifically chosen place highlighted (saffron
   border + "🎯 Your Destination" badge) both in its own summary card and
   again where it naturally appears in the stop-by-stop breakdown.
4. If your source district and destination place turn out to be in the
   same city, that's handled gracefully (0 km, a friendly "this place is
   right in your starting city" note) rather than shown as an error.

Fully multi-language (state names, city names, category names, place
names) and shares the same `getRouteStopData()` helper as Route Search
and Trip Planner, so hotels/restaurants/essential services show up at
every stop automatically.

## 7. New: Multi-City Trip Planner (start from anywhere in India → Maharashtra)

For journeys that start outside the routes already mapped in the database
(e.g. "I'm travelling from Chennai to Kolhapur"), use **Trip Planner** in
the nav bar (`plan_trip.php`).

- **Starting City** dropdown covers all 28 states + Delhi, Chandigarh,
  Puducherry and Jammu & Kashmir (one representative hub city per
  state/UT — 44 cities total) — grouped by state.
- **Destination City** dropdown is intentionally restricted to
  Maharashtra's 11 cities only, since this project's tourist data is
  Maharashtra-focused. This is enforced both in the dropdown itself and
  server-side (a tampered request with a non-Maharashtra destination is
  rejected with a translated error message).
- The app computes the best route **using its own shortest-path algorithm
  (Dijkstra) over a MySQL-only road graph** — see `includes/route_planner.php`
  and the `cities` / `city_connections` tables. No Google Maps or any
  external routing API is called, consistent with the rest of the project.
- **Two-step flow:** the initial form only asks for **Destination** and
  **Starting City** (destination shown first) — click **Plan My Trip** to
  compute the route. The "How Many Days?" field only appears *after* that,
  inside the results, pre-filled with the auto-recommended count; adjust
  it and click **Update Days** to rebuild the itinerary without
  re-selecting your cities.
  - The route is split into a **Day 1, Day 2, ... Day N itinerary**,
    grouping each stop into the day it's actually reached — based on
    cumulative driving hours to that stop (via
    `assignStopsToDays()` in `includes/route_planner.php`), not just an
    even split of stop count. A short hop near the start and a long haul
    later in the trip land in the right days automatically.
  - **Pick fewer days than recommended** (e.g. 2 days when 4 days are ideally recommended for destinations like Mumbai or multi-stop routes):
    the system automatically **optimizes the itinerary** to include only the highest-priority attractions
    (marked with `⭐ Highest Priority` and `✓ Included in N-Day Plan` badges).
    A prominent notification banner explains the adjustment with details on destination ideal days,
    selected days, and deferred attractions, alongside a one-click button to **Switch to Recommended Plan**.
    All other attractions are visibly displayed and clearly marked as
    `Not Included in N-Day Plan` and `Recommended for a Longer Trip` with reasons, so travelers know what they are missing and can plan longer trips accordingly.
  - Pick more days than there are natural stops and any day with nothing
    scheduled is shown as a travel/rest day rather than left blank or broken.

  - Works for any route/day count — nothing here is tied to a specific
    number of stops or cities.
- For **every stop along the route** (not just the final destination), it
  shows the tourist attractions and hotels linked to that city, pulled
  straight from `tourist_places` and `hotels` via their `city_id` column.
- Fully multi-language — city names, distances, and all labels respect the
  language switcher.

**How the road graph works:** `city_connections` stores direct point-to-point
segments (e.g. Ahmedabad↔Vadodara, 110 km, 1.5 hrs; or Delhi↔Jaipur, 280 km)
with administrator-curated approximate highway distances — not live traffic
data. Each state/UT's hub city is chained into a simplified national
backbone that eventually links into the Gujarat/Maharashtra corridor (e.g.
Chhattisgarh's Raipur connects directly to Nagpur; Goa's Panaji connects
directly to Sindhudurg), so a route can always be found from any state to
any Maharashtra city. Verified examples: Chennai→Kolhapur (1290 km, ~3
days), Delhi→Kolhapur (1875 km, ~5 days), Kohima→Kolhapur (2800 km, ~7
days). To extend coverage:
1. Add new rows to `cities` (Admin Panel doesn't have a UI for this yet —
   use phpMyAdmin's Insert tab, or extend `admin/` with a `manage_cities.php`
   screen).
2. Add the direct road segments connecting it to nearby cities in
   `city_connections` (distance + hours each way — only needs one row per
   pair, the planner treats it as bidirectional).
3. Link relevant `tourist_places` / `hotels` rows to the new city via
   `city_id` so they show up as a stop's recommendations.

## 8. Other improvements added

- **🌙 Dark mode toggle** — top-right of the nav bar, preference saved in the
  browser (`localStorage`) so it persists across visits.
- **🔥 Trending Routes** on the homepage — surfaces the most-searched
  Source → Destination pairs (pulled live from the `searches` table), so
  popular routes bubble up automatically as real users search.
- **Category filter on search results** — once a route returns multiple
  categories of places, a "Category" dropdown appears to narrow results
  (e.g. only Temples between Mumbai and Nashik).
- **📤 Share on WhatsApp** button on each tourist place's detail page —
  shares the place name, address and page link via `wa.me` (no API key
  needed).
- **🎬 Animated hero background** — the homepage hero plays a looping
  background video (`videos/hero-bg.mp4`, muted/autoplay/loop, with a
  `images/hero-poster.jpg` fallback frame for instant load) under an
  animated teal↔saffron gradient tint and a few softly floating decorative
  orbs, for readability and brand consistency. The **Admin Login** page
  (`admin/login.php`) shares the same animated gradient + orbs background
  (without the video, to keep the login screen lightweight) — see
  `.hero-video` / `.hero-overlay` / `.hero-shapes` / `.admin-hero` in
  `css/style.css`. Both respect `prefers-reduced-motion` and are scoped
  only to these two pages — no other page is affected.

## 9. Hotel Tiers (5-Star / Standard)

Every hotel now has a `hotel_tier` column (`5-Star` or `Standard`), shown
as a badge next to its rating everywhere hotels appear (search results,
Trip Planner, place details, `hotels.php`). **All 44 cities in the
project have at least one hotel of each tier**, so travellers can compare
budget vs. premium stays at every stop. Set the tier from **Admin Panel →
Manage Hotels** — the dropdown defaults to Standard.

## 10. Essential Services (Hospital, Medical Store, ATM, Petrol Pump)

For every route the user searches (`search.php`), every stop in the Trip
Planner (`plan_trip.php`), and every individual place's detail page
(`tourist_details.php`), the app now shows practical trip-safety info:
🏥 Hospitals, 💊 Medical Stores, 🏧 ATMs, and ⛽ Petrol Pumps — each with
name, address, contact number, and a 24×7 badge where applicable.

- Backed by a new `essential_services` table, linked to both a
  `tourist_place_id` (so it surfaces in Route Search) and a `city_id` (so
  it surfaces at the right Trip Planner stop) — the same dual-linking
  pattern already used by `hotels`.
- Seeded with 32 sample entries (one Hospital + one Medical Store + one
  ATM + one Petrol Pump for each of the 8 Maharashtra city clusters in
  the sample data).
- Manage them from **Admin Panel → Services** (`admin/manage_services.php`)
  — add/edit/delete, filter by type. Picking a **Tourist Place** in the
  form automatically sets the correct city behind the scenes, so you
  don't need to know the city ID.
- Fully multi-language (English/Hindi/Marathi) like the rest of the app.

## 11. Form Validation

Every form with a name, email, mobile or admin-username field validates
consistently, both server-side and in the browser:

- **`includes/validators.php`** — one shared source of truth
  (`isValidEmail()`, `isValidName()`, `isValidMobile()`,
  `isValidUsername()`), used by `register.php`, `login.php`,
  `profile.php` and `admin/login.php` so the rules never drift between
  pages.
- **Name** — letters and spaces only (rejects `John123`, `J0hn`, symbols).
- **Email** — standard email format (`user@example.com`), checked with
  PHP's `FILTER_VALIDATE_EMAIL` on every page that has an email field,
  including the login page (not just at registration).
- **Mobile** — exactly 10 digits, nothing else.
- **Admin username** — letters/numbers/underscore, 3-30 characters.
- Every input also has an HTML5 `pattern`/`type` attribute for instant
  browser-level feedback (same experience the email field already gave),
  and `js/script.js` strips invalid characters from name/mobile fields as
  you type.
- All error messages are translated (English/Hindi/Marathi) on the public
  site; the Admin Panel stays English-only by design (see Section 6).

## 12. Security notes

- Passwords are hashed with PHP's `password_hash()` / verified with
  `password_verify()` (bcrypt) — never stored in plain text.
- All SQL queries use PDO **prepared statements** — no raw string
  concatenation, protecting against SQL injection.
- Output is escaped with `htmlspecialchars()` (the `e()` helper) to
  prevent XSS.
- Admin pages are protected by `requireAdmin()`; user-only pages by
  `requireLogin()`.
- This is a learning/demo project — for production use you'd want CSRF
  tokens, rate limiting, and HTTPS enforcement in addition to the above.
