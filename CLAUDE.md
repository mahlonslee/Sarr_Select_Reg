The goal here is to build a database website, that has clean maintainable code that a human developer could work on without LLM/AI if need be.

Good organization and notation in the code should be a task, and using accepted code structure and best practices, without lazy or messing coding.

We will first analyze a previously built site that was hosted locally, and worked on by a combination of LLMs and with little familiarty with using LLMs for coding and how best to start and ensure a good long term maintable base from the beginning.  

The site's main focus is to allow a system where plants can be tracked, documented, and progressed through community approval throughout the lifecycle of a sarracenia plant in cultivation.

The work flow of records through the site should follow what a grower should be doing through selection.  Name the group level of Directional Cross > Seed Cross > Growout.  Where Directional Cross is the same clone parents crossed with the same pod and pollen parent orientation, done by anyone.  Seed Cross being the specific cross made by someone.  Such as person A made the cross, harvested the seeds, and made them available to others to grow out.  Even instances where Person A made the cross in lets say 2025, and again in 2026 should be considered separate.  Growout would be individual to the person who stratified then germinated the seed itself.  Many growouts could be under the seed cross, and many seed cross could be under the direction cross.  Reciprocal crosses should be separate but linked to the directional cross.

Beyond the group level where individual records are not being kept, we would then have Individual Plant Records. Assigning a unique ID to a specific unique plant.  the next stage would be Candidate, this would be plants that have been noticed for whatever reason throughout its life as something to follow up and keep an eye on, that might be worthy of being chosen as a Selection after further observation and documentation.  A selection would be the end goal of a unique plant at the grower level, usually at this stage or when possible, be backed up in another growers collection, to keep it safe and recoverable, as well as for evaluation in another persons climate, growing conditions, and their methods of cultivation.

A plant would be appropriate to label as a cultivar as it becomes more wide spread, and as it is being documented in more growers conditions, environments, and climates through seasonal growth reports, notes, and picture documentation.  

Registered Cultivars (including this site's and other accepted processes such as the ICPS Registered Cultivar status) should be plants that are shown to be exemplary, popular, with demand, and presence in  many collections, well documented with pictures, and grow reports and notes on peoples experiences.  ICPS Registered Cultivars shoudl be labeled as such on this site, but should be included as Registered Cultivars category for the website as well.

The other site was doing a pretty good job of helping me organize things and have them appear, but I am worried that construction was too jumbled and fragmentary and the code base is weak.  We can use the appearance and organization and presentation as a basis for creating a new site that is better coded, better organized, more future proof, and able to be maintained going forward, so longevity is not an issue. 

## Notes for helpers (model routing)

- The test suite (`C:\xampp\php\php.exe C:\xampp\htdocs\Sarr_Select_Reg\tests\run.php`) finishes in seconds with a short report:
  run it directly, never through a test-runner sub-agent.
- A `fixer` working here must read `docs/ARCHITECTURE.md` and `docs/DECISIONS.md` first and
  follow them. PHP files must be UTF-8 without a byte-order mark.
- Sessions start in `C:\LLM Projects\Sarr_Select_Reg`, whose CLAUDE.md holds a copy of this
  file's project text. When you change this file, copy the change there too.
