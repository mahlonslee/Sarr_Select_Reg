# Plan: the plant page, changed to the owner's mock-up

**Status: answered 2026-12-09. The owner said "Yes to all" to the nine questions of section
2: every recommendation stands, recorded as D159. All eight steps are done (section 8); the
closing check of 2026-12-10 ends the plan, and its report holds one list of what the owner
still has to decide:** `agent-reports/2026-12-10-plant-page-step8.md`, section 5. `DECISIONS.md` wins if
this file ever disagrees. Each step then adds its "as built" line to section 8.

Source: the owner, 2026-12-09: *"lets not work on the import now, lets plan to change the
plant page on the website to be like this for now"*, with the mock-up
`docs/mockups/2026-12-09-plant-page.webp`. The import (`docs/IMPORT_PLAN.md`) is set aside
by the owner for now; section 3 says how the two plans meet.

## 1. The page, card by card

### Where it starts

- **The plant page today** (`templates/plants/show.php`) has a heading line (ID, name, stage
  pill), the main photo, and one "Details" card: Name, Same name, Pod and Pollen parent,
  From (its Growout, or "Entered directly"), the date picked out or acquired, Added by, Last
  changed, then every custom field in one list. After it: Collections (a sentence and the
  holders' names), Photos, Family, Notes and grow reports, Used as a parent, Evidence,
  Stage, Moderator tools, and a link to the history.
- **A plant's name** is one optional text. Search, "Same name", the Plants list, the cross
  pages, the grower's page and the import tool all read that one text.
- **Custom fields** (Admin > Fields) each have a section heading and a key that never
  changes. **None exists in the real database yet.** They cannot be searched or sorted on
  the Plants list.
- **A collection record** is one member holding one plant (D38), with one date received and
  one source: a member, or a typed name. **A typed source name is shown to every visitor
  today** on the collection record's page; a source who is a member is hidden only when
  that member hides their own holding of the plant (D40).
- **Dates** can already be a year, a month and year, or a full day, and can be marked
  approximate. Nothing new is needed to store "Feb 2025".
- **The site has two themes,** light and dark. Every pair of colours that is put together is
  listed in `tests/Pages/ThemeContrastTest.php` and must pass in both.
- **The real database** holds two plants and two collection records. Migrations up to
  `0035` are applied; 879 tests pass.

### The cards

"Stored" says where each value would live **with the recommendations of section 2**. All
new values are optional. All are public unless the table says otherwise, because they are
facts about the plant; they are changed by the person who added the plant, Moderators and
Admins, as now (D19), and a Moderator or Admin still gives a reason on someone else's
record (D61).

| Card | Today | What changes | Stored | Nothing filled in |
|---|---|---|---|---|
| **Header** | A heading line "SARR-000119 · name" and the stage pill; the main photo below it, full width. | One card: the main photo at the left as a thumbnail (it still opens the photo), the ID, the full name, then the pills: stage (as now), hybrid class, and one for each trait that earns one (question d). The Edit button stays. | Photo, ID, name, stage: as now. The two new pills are worked out from the Makeup and Traits cards. | No photo: a plain grey square. No name: "Not named". No class or trait: only the stage pill. |
| **Identity** | Name and Same name, in the Details card. | Rows: Species or hybrid, Variety, Clone name, Breeder code, Kind of plant, Same name. | Four new built-in columns on the plant (a migration); the full name is put together from them, or typed (question a). Kind of plant: a custom field in a section named "Identity" (question e). Same name: worked out, as now. | The card is always shown. Empty rows are left out; with no part filled it shows "Name: Not named" (or the name as typed). |
| **Makeup** | Not on the page. | One line and a bar: "Simple hybrid: Flava 50%, Leucophylla 50%". Species with no share are left out. | Hybrid class: a new built-in column. Shares: a new built-in table, one line for each species of a plant. The species come from a list an Admin can add to (questions b, c). | Hidden for visitors. The person who can edit sees the card with "Not recorded" and a link to the edit form. |
| **Traits** | Not on the page. | A row for each trait, in words: "Lidless: Carrier". | A new built-in table, one line for each trait of a plant; the traits come from a list an Admin can add to; the choices are fixed (questions b, d). | Hidden for visitors when no trait is recorded; shown to the editor as above. Once one trait is recorded, every trait on the list is shown and the others read "Not recorded", as drawn. |
| **Origin** | Parents, From and the date, in the Details card. | Rows: Parents (with the links to the parents' records, as now), From (the Growout it was picked from, as now), Picked out or acquired, Wild locale, Lineage note. The "Parent plant records" forms stay in this card for the editor. | Parents, From, date: as now. Wild locale and Lineage note: custom fields in a section named "Origin" (question b). | Always shown: "Parents: Not from a recorded cross" is itself a fact. Wild locale and Lineage note are left out when empty (a custom field with no value is not drawn today either). |
| **More details** | Custom fields sit inside the Details card. | Any custom field whose section is not the name of a card above goes here, grouped by its section as now. A field marked not public is seen as it is today. | Custom fields, as now. | Hidden. |
| **Collections** | "Held in N collections" and the holders' names. | The same sentence, then a table: Grower, Received (month and year), Received as, Number, From. A later receipt of the same plant is a second line under the first. | Received as, Number and "show who it came from": new built-in columns on the collection record. Later receipts: a new built-in table (question f). | "Not recorded in any collection yet", as now. An empty cell reads "Not recorded". |
| **Photos, Family, Notes and grow reports, Used as a parent, Evidence, Stage, Moderator tools** | As today. | Nothing, except that the merge warning also names the new values as not copied. | As now. | As now. |
| **Foot** | "Added by" and "Last changed" are rows of the Details card; the history link is at the very end. | One line at the foot: "Added by …, date · last changed by …, date", with the history link beside it (question h). | As now. | "Last changed" is left out when the record was never changed (the mock-up's "never" is not printed). |

Who sees a line of the Collections table is question f. In short: a line is drawn only for
a holder who shows their name; the others stay a number in the sentence, as now (D40);
Moderators and Admins see every line (D62).

## 2. The choices for the owner

Nine questions. Each has options, what the owner would see, the cost in points of a 5-hour
window, and one recommendation. **Answer "yes to all", or name the letters to change.**
Costs are for that choice alone; section 4 adds them up.

**Two older decisions are touched and would be amended by the answer, not worked round:**
D6 ("Origin … will be a field the owner defines in the Field Builder") and D8 (lists such
as species and varieties "start empty; the owner builds them in the Field Builder"). The
recommendations keep to both where they can: Kind of plant stays a Field Builder field, and
the species and trait lists stay the owner's to edit. They part from them in one way: the
species and trait lists would start with the names in questions c and d, approved here.

### a. The name: split into parts, or one name with the parts beside it?

The mock-up's header reads `Sarracenia flava var. atropurpurea "Kimber Red Ruffles"`, and
the Identity card shows the parts. The owner's sheet writes the same plant as
`Flava Atropurpurea "Kimber Red Ruffles" MK F195`.

| Option | What you would see | Cost |
|---|---|---|
| A. One name as now; the parts are four custom fields in a section "Identity" | The header shows the name exactly as typed. The Identity card shows the parts when someone fills them. The clone name is typed twice (in Name and in Clone name), and the two can disagree. Search finds only what is in Name. No migration. | 0–1 beyond step 1 |
| **B. Four built-in parts; the full name is put together from them, unless a name is typed** | The form has Species or hybrid, Variety, Clone name, Breeder code, and under them "Full name (leave empty to have it made from the parts)". The header and every list show the full name. The Identity card shows the parts. A plant whose name does not fit the parts (a working label, "Clone 3", a cross written out) keeps a typed name. | 8–11 (step 4, a migration) |
| C. Parts only; the typed name is removed | Every name on the site is made by the same rule. But every existing and imported name would have to be cut into parts first: 503 names by hand in the sheet, since a tool can only guess where a variety ends and a clone name begins. | 14–18, and the owner's work on 503 rows |

*Recommended: B. It is what the mock-up draws, it guesses nothing, and nothing that reads
the name has to change.*

How B works, so the answer can be checked:

- **The full name is stored where the name is stored now,** each time the record is saved:
  the typed name if there is one, otherwise the parts put together. So search, "Same name",
  the Plants list, the cross pages (which show a linked parent's ID and name), the grower's
  page, the request pages and the photo pages go on reading one text and are not touched.
- **How the parts are put together:** `Sarracenia`, the species or hybrid, the variety, the
  clone name in double quotation marks, each only when filled. The parts print as typed, so
  the grower writes them as they should read ("flava", "var. atropurpurea", "× moorei").
  The breeder code is not in the full name (the mock-up leaves it out); it is shown in the
  Identity card and **search finds it too**. *If the owner wants the code in the full name,
  say so.*
- **Species or hybrid, and Variety, are text boxes that suggest what other records already
  use,** so spellings settle on one form without a list to keep. Two lists with Variety
  following Species (as custom fields can already do) would cost 3–4 points more.
- **A registered or cultivar name** is still checked as now; the rule reads the full name.
- **The two plants now in the registry** keep their names as typed ("xMoorei Hot Lips",
  "Alata (R/B x Dark Streak)") with the parts empty. The owner can fill the parts and clear
  the typed name on each, in a minute, on the edit form.
- **An import** puts each name in whole, as typed, with the parts empty, unless the owner
  adds part columns to the sheet. Nothing is cut up by a tool.

### b. Custom fields, or built-in columns?

A custom field is made under Admin > Fields with no programmer. A built-in column is made by
a migration and is part of the site's code.

**Can a page rely on a custom field?** Partly. Each has a key (made from its first label)
that never changes, so code could look for the field keyed `hybrid_class`. Four things make
that weak for anything the page *draws* rather than prints:

1. An Admin can retire the field or reword its choices, and the bar or the pill would then
   vanish or show the wrong thing with nothing to say why.
2. A dropdown stores which choice was picked, not what it means. To draw "Lidless carrier"
   the page would have to match on the wording of a choice.
3. A new copy of the site (the tests, the test site, a restore on a host) has no custom
   fields at all, so the page's main cards would rest on something that is not there until
   someone makes it by hand in the right way.
4. The Plants list cannot filter on custom fields (question i).

| Option | What you would see | Cost |
|---|---|---|
| A. Everything as custom fields; the page looks them up by key | The mock-up's page, with no migration. The four weaknesses above. No filters on the Plants list. | 9–12 for Makeup, Traits and their pills together |
| **B. Built-in for what the page draws or the list filters; custom fields for plain text** | Built-in: hybrid class, species shares, traits (and the name parts of question a, and the collection record's columns of question f). Custom fields: Wild locale, Lineage note, Kind of plant, and anything the owner adds later. A custom field appears **inside the card whose title is its section heading** ("Identity", "Origin", "Makeup", "Traits"), so the owner can add a row to any card without a programmer; any other section goes to "More details". | 16–21 (steps 2 and 3, two migrations) |
| C. Everything built-in | As B, with Wild locale, Lineage note and Kind of plant as columns too. Rewording or retiring one later needs a programmer. | 1–2 more than B |

*Recommended: B. What the page draws has to be something the code can count on; what it
only prints is better left in the owner's hands (D6, D8). If a custom field's section is
misspelt, nothing breaks: the row shows under "More details".*

**The custom fields to make under B** (by the owner, under Admin > Fields, on Plant; the
step that builds the cards ends with this list written out with each box to tick):

| Label | Section | Kind | Public |
|---|---|---|---|
| Kind of plant | Identity | Dropdown (question e) | yes |
| Wild locale | Origin | Short text | yes |
| Lineage note | Origin | Long text | yes |

### c. The species list, the shares and the hybrid class

| Question | Options | Recommended |
|---|---|---|
| **Which species?** | The nine columns of the owner's sheet (Alata, Flava, Leucophylla, Minor, Psittacina, Purpurea, Rubra, Alabamensis, Oreophila); or those plus Jonesii and Rosea, which some growers keep as species of their own. | **The nine, with Jonesii and Rosea added only if the owner says so.** |
| **Fixed, or editable?** | Fixed in the code; or a list under Admin > Lists that an Admin can add to, rename, reorder and retire (never delete, so old records keep their meaning). | **Editable.** What counts as a species is argued over, and the site is for every grower. Cost: 1–2 points more than fixed. |
| **Must the shares add to 100?** | Must be exactly 100; or may be less, with the rest shown as "Unknown"; or no check. | **May be less, never more.** "Flava 50%, Unknown 50%" is honest for a plant with one unknown parent. Shares may have decimals (12.5). |
| **Hybrid class: typed, or worked out from the shares?** | Worked out (one species is Pure, two is Simple, more is Complex); or chosen by the grower from Pure species, Simple hybrid, Complex hybrid. | **Chosen.** A backcross has two species and is not a simple hybrid, and a grower may know the class without knowing the shares. One check only: "Pure species" cannot have two species in its shares. |

What the owner would see: on the form, a "Makeup" group with the class dropdown and a small
number box for each species on the list. On the page, the line and the bar. The bar gives
each species its own colour, in list order, with a thin gap between the parts; the words
beside it always say the same thing, so nobody has to tell colours apart to read it. The
three class names are fixed in the code, as the stage names are. Cost: in step 2 (9–12).

*The owner's own words for the three classes are wanted if "Pure species", "Simple hybrid"
and "Complex hybrid" are not right, and what makes a hybrid "simple" in the sheet.*

### d. The traits, their choices and their pills

| Question | Options | Recommended |
|---|---|---|
| **Which traits?** | The four of the sheet (Anthocyanin-free, Lidless, Veinless, Dwarf), fixed; or a list an Admin can add to, starting with those four. | **A list, starting with the four.** Another grower's plant may have a trait the owner's sheet has no column for. |
| **The choices** | Shows the trait; Carrier; 66% possible carrier; 50% possible carrier; 25% possible carrier; Unsure. Left empty: "Not recorded". A seventh, "Tested: does not carry it", is possible. | **The six, fixed in the code,** because the pill depends on knowing which is which. Add the seventh only if the owner wants it. |
| **Which earn a pill in the header?** | Every recorded trait; or only "Shows the trait" and "Carrier"; or only "Shows the trait". | **"Shows the trait" and "Carrier".** The pill reads "Anthocyanin-free" for a plant that shows it and "Lidless carrier" for a carrier. A possible carrier and "Unsure" are in the card only, so the header does not state a chance as a fact. |

Cost: in step 3 (7–9). **The meaning of the sheet's numbers (2, 1, 0.66, 0.5, 0.25) is
still a guess** and stays question 9 of the import plan; this question settles only the
words the site offers. The owner's wording for each choice is wanted.

### e. "Kind of plant" and "Received as"

They are two facts. *Kind of plant* is about the plant: is this record an established clone
that exists as divisions, or one seedling? *Received as* is about one grower's piece of it:
did it arrive as a division, a seedling, seed, or from tissue culture?

| Option | What you would see | Cost |
|---|---|---|
| A. Only "Received as", on the collection record | The Collections table has the column; the Identity card has no "Kind of plant". | 0 (within question f) |
| **B. Both: "Kind of plant" a custom dropdown on the plant, "Received as" a built-in column on the collection record** | As the mock-up. Kind of plant: "Division of an established clone", "Seed-grown individual", and whatever the owner adds; it is the Origin field D6 foresaw. Received as: Division, Seedling, Seed, Tissue culture, Unsure. A plant picked out of a Growout needs neither typed: its Origin card already says so. | 0–1 beyond steps 1 and 5 |
| C. Only "Kind of plant", on the plant | The Collections table loses its "Received as" column; two growers who got the same clone in different ways cannot say so. | 0 |

*Recommended: B. The words for both lists are the owner's to approve; the five for
"Received as" would be fixed in the code and the ones for "Kind of plant" are the owner's
own list.*

### f. The Collections table

| Question | Options | Recommended |
|---|---|---|
| **Columns** | Grower, Received, Received as, Number, From (as drawn); or without Number. | **As drawn.** "Number" is how many were received on that line, not how many are alive now (the divisions a grower lists on their own record say that, D38). |
| **Whose lines does a visitor see?** | Only holders who show their name; or a line for every holder, the hidden ones as "a member who does not show their name". | **Only holders who show their name.** A date and a source beside a hidden name could give the holder away. The sentence above the table still counts everyone (D40); Moderators and Admins see every line, marked (D62); a holder always sees their own. |
| **May a source's name be shown?** | (1) As the collection record's page does today: a typed name is public; a member is named unless they hide their own holding. (2) A tick-box on each collection record, "Show who I received this from", **unticked to start**, used by both pages. (3) "From" only for the holder, Moderators and Admins. | **(2).** A typed name is a person who has not joined and was not asked. This makes the collection record's page **less** open than it is today: the two holdings now in the registry would stop showing their source until the owner ticks the box. The rule for a member who hides their holding stays on top of it. |
| **A later receipt of the same plant** | (1) A dated note on the collection record; one line per holder in the table. (2) Receipt lines: the record's own date and source are the first line, and each later receipt is a further line with its own date, "received as", number and source. (3) Use the division lines (D38) for it. | **(2).** Where a second piece came from is the provenance a registry is for, and the mock-up draws it. It is a new table and a migration (step 6). D38 stands: still one collection record per plant per member. (3) would mix "a piece I have" with "a delivery I got". |

Cost: the columns, the tick-box and the table 8–10 (step 5, a migration); the receipt lines
6–8 (step 6, a migration). Taking (1) for the later receipt drops step 6.

### g. Month-and-year dates

| Option | What you would see | Cost |
|---|---|---|
| **A. The plant page's table shows month and year, whatever was typed; the collection record's own page shows the date as typed** | "Feb 2025" in the table; "19 Feb 2025" on the record. A date typed as a year only shows as the year. "About" stays when the date is marked approximate. | 0–1 (within step 5) |
| B. The table shows the date as typed | "19 Feb 2025" in the table. | 0 |
| C. The site stops keeping the day | Not advised: a grower who knows the day should be able to keep it. | 3–4 |

*Recommended: A.*

### h. "Added by" at the foot: does it change anything for Moderators?

No. It is the same line in a new place: the same people see it, the name still links to the
grower's page by the same rule, and the history link sits beside it.

| Option | What you would see | Cost |
|---|---|---|
| **A. Move it only** | "Added by the owner, 9 Dec 2026 · last changed by …, date · History". | 0 (within step 1) |
| B. Also show Moderators and Admins the last few changes there | A short list above the foot line. The history page already has it one click away. | 2–3 |

*Recommended: A.*

### i. The Plants list: class, species and trait columns and filters

The mock-up does not draw it. Today the list has Photo, ID, Name, Pod parent × pollen
parent, From, Stage, Added by, Added, with a search box and a Stage filter.

| Option | What you would see | Cost |
|---|---|---|
| A. Not at all | The list as now. | 0 |
| **B. Later, as a step of its own, after the owner has seen the new page with real plants** | Filters: Class; Species ("every plant with Flava in it"); Trait ("shows" or "carries"). A column "Makeup" in short ("Flava 50, Leuco. 50"), and trait pills under the name. Which of today's columns give way is asked then. | 8–11 (step 7, no migration) |
| C. Now, with the page | The same, before anyone has used the fields. | 8–11 |

*Recommended: B. It is only possible at this cost because question b puts these values in
built-in columns; with custom fields it would be a larger job (a filter over any custom
field, 12–16).*

## 3. Effects elsewhere

- **The add and edit forms** (`templates/plants/form.php`) gain three groups in the page's
  order: Identity (the four parts and the full name), Makeup (class and shares), Traits (a
  dropdown for each trait). Custom fields keep their place and their section headings.
  Every new box is optional; nothing new is asked when a plant is picked out of a Growout.
- **The collection record's page and form** gain Received as, Number, the "show who I
  received this from" box and, with step 6, the receipt lines with add, change and remove.
- **The change log and history.** The new built-in values are saved through the site's own
  services, so each change is in the plant's or the collection record's history with the
  old and new value, and a Moderator's reason, as for the name today. The species and trait
  lists are changed under Admin > Lists, which is logged already.
- **Merging two records** copies none of the new values, as it copies no name or custom
  field today; the warning beside the button says so.
- **Pages that show a plant's name** (Plants list, grower's page, cross, Seed Cross and
  Growout pages, Home, photo, request and collection pages) read the stored full name and
  are not changed. Pills for class and traits are on the plant page only, until step 7.
- **The grower's page** lists holdings by plant; it gains nothing in this plan.
- **Evidence and stage rules** do not read any of the new values.
- **Phone width.** The header card stacks (photo above the text) and the pills wrap. Makeup
  and Traits sit side by side on a wide screen and one above the other on a phone. The
  Collections table scrolls sideways inside its card, like the stage history table.
- **Accessibility.** The cards keep real headings in order; the bar has a text equivalent
  (the line beside it) and is hidden from screen readers; a pill is text, not colour alone;
  the table has proper column headings. The plant page is already in the list in
  `tests/Pages/AccessibilityTest.php`; a plant with every card filled is added to its data.
- **Theme contrast.** New colours, each in the light and the dark theme, each pair added to
  `tests/Pages/ThemeContrastTest.php`: the class pill and the trait pill (text on its
  background, 4.5 to 1), and one colour for each place in the species bar (3 to 1 against
  the card). The bar has a fixed run of colours used in list order; a species past the end
  of the run starts it again, which the words beside the bar make harmless.
- **Speed.** The page reads two more small tables for one plant. The Collections table
  keeps its "Show more" batches. Measured in the closing step against Phase 9's figures.
- **The documents.** Each step brings `ARCHITECTURE.md`, `DATA_MODEL.md` and
  `CHANGELOG.md` up to date for what it built.

### How this meets the import plan (`docs/IMPORT_PLAN.md`)

| Its question | What this plan does to it |
|---|---|
| 4 (species, traits, class, locale as fields) | **Settled, differently from its recommendation:** class, shares and traits become built-in (its option C, without the list filters); locale stays a custom field. Its step 1 shrinks to almost nothing, about 4–6 points less. The sheet's one mixed column "Locale or Genetics" would go in whole as the Lineage note; Wild locale is filled only where the owner splits it in the sheet. |
| 5 (a "Seed" row) | **Partly:** "Received as" exists with Seed and Seedling as choices. Whether "Seed" in the sheet means seeds or a seedling stays the owner's to say. |
| 6 (the count) | **Partly:** "Number" exists on the collection record. What a count of 0 means stays open. |
| 7 (repeated names) | Which rows are one plant stays open. With question f as recommended, a later receipt becomes a receipt line, not a private note. |
| 8 (sources) | Stays open, and gains a part: whether the import ticks "show who I received this from" on its records. |
| 9 (trait numbers) | **The words are settled** by question d. What each number means stays open. |
| 1, 2, 3, 10, 11 | Untouched. |
| The names | Go in whole, as typed; the parts stay empty unless the sheet gains columns for them. |

The page is best built before the import's step 1, so the import fills fields that exist.

## 4. The steps, one fresh session each

Estimates are points of a 5-hour window. Phase 9's steps cost 6 to 9 each. **Every
migration is written as the next free number (the first would be `0036`), tried on a copy
of the database first, and applied to the real one only through `tools\migrate.php`.**

| # | Step | What done looks like | Needs | Migration | Est. |
|---|---|---|---|---|---|
| 0 | **The answers recorded** | The owner's answers written as a numbered decision, with the changes to D6 and D8 named; this plan's status line changed. Nothing built. | all nine | no | 1–2 |
| 1 | **The cards, with what is on record now** | The plant page in the mock-up's order: header card, Identity (name and Same name), Origin, More details, Collections as now, the foot line. Custom fields join the card named by their section. The rules for an empty card. Phone width checked on the test site. The list of custom fields for the owner to make (question b) written out. Tests for each card, for a visitor and an editor. | b, h | no | 6–8 |
| 2 | **Makeup** | Class and shares on the form, checked and saved through a service of their own, with history; the species list under Admin > Lists; the Makeup card with its line and bar; the class pill; the colours in the contrast test. | b, c | yes | 9–12 |
| 3 | **Traits** | The traits on the form and saved with history; the trait list under Admin > Lists; the Traits card; the trait pills; the colours in the contrast test. | b, d | yes | 7–9 |
| 4 | **The name in parts** | The four parts on the form with their suggestions; the full name made from them or typed, stored where the name is now; the Identity rows; search finds the breeder code. Tests that search, "Same name", the Plants list and a cross page show the same as before for a typed name, and the made name for a plant with parts. | a | yes | 8–11 |
| 5 | **The Collections table** | Received as, Number and the "show who I received this from" box on the collection record's form and page; the table on the plant page with month-and-year dates; tried as a visitor, two growers, a Moderator and an Admin on the test site, each seeing only their due. | e, f, g | yes | 8–10 |
| 6 | **Later receipts** | A receipt can be added to, changed on and taken off a collection record, with history; it shows as a further line on both pages under the same rules as step 5. *Dropped if a later receipt is to be a note.* | f | yes | 6–8 |
| 7 | **The Plants list** *(optional, question i)* | The filters and the columns the owner chose, with tests and the list timed with the large test data. | i; steps 2, 3 | no | 8–11 |
| 8 | **The closing check** | The plant page, both forms and the collection record tried as each role on the test site, at phone width, in both themes; the suite and the speed figures; the "as built" points listed for the owner; the handoff brought up to date. | steps 1–6 | no | 5–7 |

**All of it, with the recommendations: about 58–78 points** (50–67 without step 7), some 8
to 11 points of the week, over at least four 5-hour windows. Steps run in the order shown.
Step 1 changes the look with no change to the database, so the owner can see the layout
before any migration is written. Steps 2 to 6 each stand on step 1 only and could be taken
in another order if the owner wants one part sooner.

What a different answer adds or takes away:

- Question a as A (the parts as custom fields): step 4 goes, **8–11 points less**.
- Question b as A (everything as custom fields): steps 2 and 3 become one step of 9–12, no
  migration, **about 7–9 points less**, and step 7 becomes 12–16 or is dropped.
- Question c with a fixed species list, or d with four fixed traits: 1–2 points less each.
- Question f with a later receipt as a note: step 6 goes, **6–8 points less**.
- Question f with the source shown as today: about 1 point less, and no change to what the
  collection record's page shows.
- Question i as A: step 7 goes, 8–11 points less.
- **The cheapest page that still looks like the mock-up** (a: A, b: A, later receipt a
  note, no list step): steps 0, 1, one step for Makeup and Traits, 5 and 8: about 29–39.

## 5. What is left out, and why

- **Reading parts, species or parents out of existing names.** Nothing is guessed from text.
- **Working out a plant's shares from its parents.** A plant from a recorded cross could
  inherit half of each parent's makeup; that is a job of its own once parents carry shares.
- **Makeup, traits or name parts on crosses, Seed Crosses and Growouts.** This plan is the
  plant page only.
- **Pills for class and traits on other pages** (cross pages, the grower's page, Home),
  until the owner has seen them on the plant page.
- **A filter over any custom field** on the Plants list (step 7 filters the built-in
  values only).
- **Lists for Species or hybrid and Variety in the name** (they are text boxes with
  suggestions); and botanical typesetting such as italics.
- **Linking a typed source to a member who joins later,** and accounts for sources.
- **Counting what is alive now.** "Number" is what was received; the divisions a grower
  lists on their record stay the only count of what is growing.
- **The import itself,** set aside by the owner; and the items waiting in the handoff from
  Phases 8 and 9.

## 6. Rules for every step

- Read `docs/handoff.md`, this plan, the mock-up, and the sections of `ARCHITECTURE.md`
  named in the step's brief ("Custom fields (the Field Builder)" and the sections on plants
  and collections). Search `DECISIONS.md` by number; do not read it whole.
- Usage read with `mcp__ccd_session_mgmt__get_usage` before and after; an estimate before
  any work; stop and report if a step passes twice its estimate or the 5-hour window
  passes 75%.
- A site-folder backup before and after each step.
- **The real database is changed only by a migration run through `tools\migrate.php`,**
  after the same migration has run on a copy and the suite has passed against it. The
  owner makes the custom fields of question b by hand under Admin > Fields; no step writes
  them into the real database.
- Nobody signs in on the real site. Looking in a browser is done on the test site, which is
  switched off again at the end of the step.
- Tests first where a rule is added; the whole suite passes at the end of each step. A new
  pair of colours goes in `tests/Pages/ThemeContrastTest.php` in the step that adds it.
- New code goes in classes of its own (a page asks a reader, an action is a service);
  `PlantController`, `GrowerCopyService` and the other files already past 400 lines do not
  grow by more than the calls they need.
- Every new field is optional, has a line of help in plain words, and must make sense for
  any member entering any plant, not only the owner's collection.
- A choice the plan left open is made the simple way and listed "as built" for the owner; a
  choice that would make something private public, or guess a fact about a plant, stops the
  step with a question.

## 7. Facts checked while planning (2026-12-09)

- No custom field exists in the real database; it holds two plants ("xMoorei Hot Lips",
  "Alata (R/B x Dark Streak)") and two collection records.
- A custom field's key is made from its first label and never changes
  (`src/Fields/FieldDefinitionService.php`).
- A typed source name is shown to every visitor on the collection record's page
  (`GrowerCopyService::sourceShownTo()`).
- `grower_copies` allows one record per plant per member, with one date and one source.
- Dates are kept as a year, a month and year, or a day, with an "approximate" mark
  (`src/Core/PartialDate.php`).
- Admin > Lists could not mark a list as one the site itself uses; step 2 added it
  (`option_lists.system_key`, `OptionList::isSystem()`). Step 3's trait list uses the same.

## 8. As built

- **Step 0, 2026-12-09:** the owner's "Yes to all" recorded as D159, with the changes to D6
  and D8 named. Still wanted from the owner: their own words for the classes, the trait
  choices, "Kind of plant" and "Received as"; whether Jonesii and Rosea join the species
  list. Nothing built.
- **Step 1, 2026-12-09:** the page is a run of cards: header (thumbnail or grey square, ID,
  name or "Not named", stage pill, Edit), Identity, Origin, More details (hidden when
  empty), Collections as before, the rest as before, and the foot line. No migration.
  `Plants\PlantCards` sorts custom fields into cards by section heading. As built: a
  "Makeup" or "Traits" section shows under More details until its card exists; headings
  are matched without regard to capitals; "Pod parent" and "Pollen parent" stay two rows;
  the header's photo is the 140 px thumbnail and its caption is no longer printed on the
  page; the ID and name are one heading; in Identity the custom fields stand between Name
  and Same name; the grey square is the page's background colour; the foot line stands
  under the last card. 900 tests pass. Report, screenshots and the list of custom fields
  for the owner to make: `agent-reports/2026-12-09-plant-page-step1.md`.
- **Step 2, 2026-12-09:** Makeup. Migration `0036` (applied to the real database):
  `plants.hybrid_class`, `plant_species_shares`, and the species list as a list the site
  itself uses (`option_lists.system_key`). The "Makeup" group on the add and edit forms
  (not on pick-out), `Plants\PlantMakeupService` with history and the Moderator's reason,
  the Makeup card (line and bar) between Identity and Origin, the class pill. As built: the
  list is named "Sarracenia species"; a species is never deleted, even an unused one; at
  most two decimals; 0 means no share; the form's help explains the classes in the plan's
  words; eight bar colours, by the species' place in the list (the ninth takes the first
  again; "Sort A–Z" changes the colours); the bar is an SVG at most 560 px wide; one colour
  for the class pill; a makeup change counts as "last changed". 936 tests pass. Report and
  screenshots: `agent-reports/2026-12-09-plant-page-step2.md`.
- **Step 3, 2026-12-09:** Traits. Migration `0037` (applied to the real database, out of
  order: see the report's section 0): `plant_traits` and the trait list as a list the site
  itself uses. The "Traits" group on the add and edit forms (not on pick-out),
  `Plants\PlantTraitService` with history and the Moderator's reason, the Traits card
  beside Makeup, the trait pills after the class pill. As built: the list is named "Plant
  traits"; a trait is never deleted, even an unused one; the help's words for the six
  choices are the session's until the owner gives theirs; the card has no line listing the
  choices; one colour for every trait pill; a retired trait still shows on a plant that
  has it; a trait change counts as "last changed"; the two cards stand side by side from
  about 740 px. 964 tests pass. Report and screenshots:
  `agent-reports/2026-12-09-plant-page-step3.md`.
- **Step 4, 2026-12-09:** the name in parts. Migration `0038` (applied to the real
  database, in order): four parts on `plants`, `breeder_code_key`, `name_from_parts`.
  `Plants\PlantName` makes the full name, stored in `plants.name` on every save; the
  "Identity" group on the add, edit and pick-out forms with suggestions; the Identity
  card's rows; search by breeder code; history. As built: the pick-out form has the group
  too; the card's "Name" row is left out for a made name; a clone name is stored without
  the quotation marks typed around it; a breeder code alone makes no name; a part is at
  most 60 characters; suggestions are case-sensitive, most used first; the history lists
  parts by column name; the help's words are the session's. 1006 tests pass. Report and
  screenshots: `agent-reports/2026-12-09-plant-page-step4.md`.
- **Step 5, 2026-12-09:** migration `0039` (applied to the real database); Received as,
  Number and "Show who I received this from" on the collection record; one source rule; the
  Collections table. As built: a hidden source reads "Not shown"; "c. " for approximate
  dates; only the holder ticks the box; a holder always sees their own line. 1017 tests
  pass. Not seen in a browser. Report: `agent-reports/2026-12-09-plant-page-step5.md`.
- **Step 6, 2026-12-09:** later receipts. Migration `0040` (`copy_receipts`, applied to the
  real database, in order); add, change and take off on the record, with history and the
  Moderator's reason; a "Later receipts" card on the record's page; further lines under
  their holder in the plant page's table, same source rule. As built: at least one box
  filled; the date not before the record's own nor after "no longer held"; listed by date;
  allowed on an ended record; "Take off" deletes, the history keeps it; the history names
  columns. 1027 tests pass. Checked in a browser. Report:
  `agent-reports/2026-12-09-plant-page-step6.md`.
- **Step 7, 2026-12-10:** the Plants list. No migration. Class, species and trait filters
  (`PlantListFilter`, `TraitMatch`) working with the search and stage, in the address; the
  line "N plants match: …"; the Makeup column in short and the class and trait pills under
  the name; no column removed. As built: "carries" means recorded as "Carrier" only, and
  the default "shows or carries" lists both; a possible carrier or "Unsure" is never
  listed; a species name over 7 letters is cut to 5 and a full stop ("Leuco.", "Purpu."),
  the full line as a tooltip; the class is a pill under the name, not in the Makeup
  column; what the shares leave reads "Unknown 25"; retired species and traits stay in
  the filters, marked "(retired)"; "Added by" and "Added" hide at phone width (≤ 700 px),
  the rest still scrolls sideways in its card on a phone. 1042 tests pass. 45–70 ms a
  page with 10,000 plants. Checked in a browser. Report:
  `agent-reports/2026-12-10-plant-page-step7.md`.
- **Step 8, 2026-12-10:** the closing check. No code changed, no bug found, no migration.
  The plant page, both plant forms, the collection record's page and form, the receipt form
  and the Plants list tried on the test site with the large data as a visitor, the holder,
  another (hidden) holder, a Moderator and an Admin (curl), at 1280 and 375 px in both
  themes (browser). Every private thing stayed hidden; the hidden holding's record page
  still shows its ticked sources (known). No page wider than the screen; three tables
  scroll in their cards on a phone (the Plants list, Collections, and Stage). The popular
  plant's page 103–126 ms, the big collector's 330–360 ms, the list 26–69 ms. 1042 tests
  pass. The owner's list of 25 open points: `agent-reports/2026-12-10-plant-page-step8.md`,
  section 5.
