# Mutation testing

The unit tests and the code have one author, so a green suite says little by itself. This check asks the other
question: **when the code is wrong, does a test fail?**

Pest changes one detail of the code at a time (a *mutant*: `>` becomes `>=`, a call is removed, a `return` comes too
early) and runs the tests that execute that line. A mutant no test notices *survived*: the suite would let that wrong
answer through. The **score** is the share of mutants that were noticed. Code that no test runs counts against it.

## Run it

```bash
composer mutate                                                               # everything, about 15 seconds on 8 cores
tests/mutation/run.sh --path=modules/maintenancemode/src/AllowList.php --min=0   # one class, while you write its tests
tests/mutation/run.sh --id=01612b013a4aa10d                                   # one mutant again, by the id printed with it
```

It needs PHP with a coverage driver (pcov). Where PHP has none, the script starts itself again in a PHP 8.4 container
(`Dockerfile`, built on first use on top of the lab's WordPress image). The container gets a copy of the repo, no
network and no privileges: a mutant is this plugin with a fault put in, and one of them may write or delete files. CI
installs pcov itself (job *Mutation tests*) and needs no container.

Mutated: `modules/maintenancemode/src` (the core: who is let through, the allow-list, the status and headers each mode
answers with, what is read from missing or damaged settings, the panel, the purge after a save) and
`modules/maintenancemode-wordpress/src/Updates.php` (the update notice). The adapters are tested on real sites
(`tests/e2e/`) and with doubles of the CMS in the unit tests, not here. A new path goes into `paths` in `settings`
**and** into `<source>` in `phpunit.xml`; without the second, every mutant in it counts as not covered.

## The number

`min` in `settings` (beside `run.sh`) is the lowest score a run may have; below it the command fails. It only moves up:
raise it when the score has risen by a whole percent.

| Run | Mutants | Noticed | Survived | Not covered | Score |
|---|---|---|---|---|---|
| 2026-12-31, first, with the tests the plugin had | 550 | 420 | 86 | 44 | 76.36 % |
| 2026-12-31, with the tests of the allow-list, of missing and damaged settings, of each whole answer, of the purge after a save, of the log lines and of the panel | 550 | 526 | 11 | 13 | 95.64 % |
| 2026-12-31, after the three lists of the settings panel got their names | 557 | 533 | 11 | 13 | 95.69 % |

What the first run showed. In **who is let through**: the allow-list could stop reading at the first invalid entry and
lose every rule after it, or drop a rule a developer hands over as an object, without a test failing; nothing tried an
object that reads like an array where a rule or the settings should be; a setting that is not there could count as "on"
(`enabled`, `index`); the refusal of an API request could lose its no-index. No unit test ran the listener that empties
the page caches after a save, nor the one that shows the defaults in the customizer; the log lines and the wording of
the panel were not compared. The suites on real sites covered part of it; a unit test now fails for each. No defect was
found: the code answered every new test right the first time.

## When the score falls

A change came in without a test that would notice it going wrong.

1. Read the list above the score: every survivor has its file and line, the change that was made, and an id.
2. For each one in the code you changed, write the test that fails with that change. Compare whole results (`toBe`):
   a `toContain` lets output through that is wrong beside the match.
3. A mutant that no input can tell from the code is *equivalent*. Add it to the groups below, with the reason.
4. Never lower `min` to get a push through. If the score fell because code was removed, say so in the commit.

A survivor in `Policy`, `AllowList`, `Rule`, `Request`, `Decision` or `Settings` is never just a number: that code
decides whether a visitor gets the real site. Write its test.

## Survivors that stay

**Not covered, 13.** All on lines PHP does not execute: constants (the limits and the default of Retry-After, the
positions hidden around the page, the number of pages in the picker, the size limit of the update file). Pest reports a
mutant there as not covered whatever the tests do. What those constants hold is tested at its edges (59 and 60 seconds,
a week and more, the 3600 the customizer shows, 500 pages asked for).

**Survived, 11.** Read line by line on 2026-12-31; each is a change no input can tell from the code:

| Where | Mutants | Why they stay |
|---|---|---|
| `Settings` | 3 | A page that is not there read as -1 instead of 0: no page either way. Page 0 refused instead of accepted: 0 is "no page" either way. Another unknown text instead of the empty one for a mode that is no text: no such mode either way |
| `Rule` | 1 | The same for the channel: another unknown text is no channel either |
| `Decision` | 1 | The default of the reason: every answer names its own |
| `Log` | 2 | A cast of what is a text already; a slash at the end of the folder (`a//b` is the file `a/b`) |
| `Typed` | 1 | A cast of an array key: PHP turns a key of digits back into a number |
| `Updates` | 3 | The same three in every Yoolab plugin: the file comes from one source, with its tests |

## Traps

- **Never pass `--processes`.** Pest hands it to the run of every mutant, PHPUnit refuses the unknown option, and a run
  that fails counts as a mutant noticed: 100 % of the covered code, meaning nothing. `--parallel` alone uses the CPUs
  the process may use.
- **Every test file must run alone.** `--parallel` gives each file its own process; a class or function defined in
  another test file is not there.
- **`composer mutate` has no time limit** (Composer stops other scripts after 300 seconds).
- Ids change with the path of the repo and with every edit of the file: they are good for one sitting.
