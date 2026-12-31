# README.md

The README in the root of a provider package is the manual of the package: what the package is, what it gives an app, and how it is installed, used, configured and tested. One text serves three readers: the developer who decides whether the package fits a need, the developer who builds on it, and the AI session that knows nothing about the package but this file.

[Documentation](https://github.com/citomni/docs/blob/main/contribute/CONVENTIONS.md#documentation) in the CitOmni conventions has the rules for every technical document, those for code examples, links and typography included. This guide adds the rules for the root README of a package. The README of a test suite follows [`tests/README.md`](tests/README.md).

## The standard

Write at the level of a PhD in computer science. The level lies in the method and in the exactness of the language: A reader with that training meets no undefined term, no claim without a ground, and no conclusion that does not follow. It does not lie in the vocabulary. Where a plain word is as exact as a learned one, use the plain word.

### Claims

- **Ground every statement.** Its ground is the source, a test, a run of the example, or a published standard cited by its identifier, such as RFC 9110. Consult the ground for the statement at hand; memory is not one. Leave out what you could not check, and say so in the delivery.
- **Write what an observation could refute.** No observation contradicts "lightweight", "robust" or "designed for performance". Name the mechanism behind the word, such as "a job decodes its source once, however many outputs it has", or give a measurement with its workload and environment, as [Measuring changes](https://github.com/citomni/docs/blob/main/contribute/CONVENTIONS.md#measuring-changes) requires. A measurement speaks for the case that was measured. A conclusion beyond it needs the mechanism as its ground, and further measurements where the mechanism could give way, such as where a query optimizer chooses another plan.
- **Quantify exactly.** "Never", "always", "every" and "only" speak of all cases. Use them where the code or the schema enforces the statement, and name the exception where there is one.
- **Say whether a list is complete.** "Such as" marks a selection; a list without it is read as complete. "Typically", "usually" and "where relevant" hide a condition: State the condition.
- **Keep four kinds of statement apart**, because the reader acts differently on each:
    - A precondition is what the app or the caller must ensure. Say what happens when it does not hold.
    - A guarantee is what the package ensures in return. Say how far it reaches: which failures, concurrent calls and interruptions it covers.
    - A limitation is what the package does not do, although a reader could expect it.
    - A rationale is why something is so. Give it where a reader would expect another solution, and say what speaks against that solution.
- **Describe failure as carefully as success.** For each failure that a user can meet, say how it shows and what it leaves changed.
- **Express cost in what it depends on**, such as queries per page or decodes per job, and name the input that it grows with.

### Terms

- Define the terms of the package's domain in What this package is, before another section uses them. A definition decides every case: "From its start until its end" leaves open whether the end belongs to the interval; "from its start up to, but not including, its end" does not.
- Use one term for one concept, and use it every time. A synonym makes the reader look for a difference that is not there.
- Use the terms of the framework, such as provider, service, cfg and route, as citomni/docs does, and do not define them again. Write an identifier as the code does, in backticks.

### Time

- Describe the package at the commit that the README belongs to, in the present tense. "Currently", "now" and "new" say nothing beyond that, and become false without a diff.
- An example works on every date, because a reader copies it years later. Use a relative time, such as `new \DateTimeImmutable('+1 day')`, where a fixed date would one day lie in the past. Sample output may show the date of its run.
- No plans and no history. A missing capability is a limitation, stated without a promise. A release is described in its release notes, and a migration at the top of its file.
- Repeat no version that `composer.json` states. What it cannot state stays: the version of a database server, and the release on which something was observed or measured.

### Language

- What the package does stands in the indicative: "rejects", not "should reject". "Must" states a requirement on the reader, "may" a permission and "can" a possibility. "Should" marks a recommendation and comes with its reason.
- Name who acts: "The app imports the schema", not "the schema is imported", unless it makes no difference who does.
- Join a claim to its reason or its consequence, with words such as "because", "so" and "unless", and let a paragraph develop one thought. A row of paragraphs of one sentence each is a row of assertions, and leaves their connection to the reader.
- Prose carries reasoning, a list parallel items, a numbered list an order, and a table items with the same attributes.
- Leave out words that carry no information, such as "simply", "just", "naturally" and "of course", and all praise of the package.
- Humor is welcome when it is dry, nerdy and intelligent. It is short and accurate, and never obscures a contract, a failure case or a security warning. The test: Delete the remark, and no fact is lost.

## Where a fact belongs

Every fact has one home, as the [CitOmni Documentation Contract](https://github.com/citomni/docs/blob/main/contribute/documentation-contract.md) requires. The README has the facts about using the package; of a fact with another home, it says what the user needs and links there.

| Fact | Home |
|---|---|
| The contract of a class, method or constant | Its PHPDoc |
| The meaning, unit and default of a cfg key | The comment in `src/Boot/Registry.php` |
| Required versions of PHP, extensions and packages | `composer.json` |
| What a suite covers, and its expected totals | `tests/<suite>/README.md` |
| A long treatment of one subject, or the record of a decision about the package | `docs/` and `docs/decisions/` of the package |
| How the files of a package are written | This guide tree |
| The behavior of another package | The README of that package |
| A concept or a contract that spans packages | citomni/docs |

The same holds within the README. One section has the fact, and a section that needs it links there. The introduction and Highlights are the exceptions: They summarize what later sections establish.

## Structure

The sections come in this order, with these headings. A section with a condition is there exactly when the condition holds, so its absence tells the reader something too.

| Section | Present | Holds |
|---|---|---|
| Title and introduction | Always | `# <Vendor> <Package>` in words, such as `# CitOmni Image`; one sentence on what the package does; one to three paragraphs on the problem, the approach and the boundary. No badges and no table of contents. |
| Highlights | When the package has several independent capabilities | At most eight properties that distinguish the package, one sentence each, with a link to the section that establishes it. No property that every CitOmni package has. |
| What this package is | Always | The model: the terms with their definitions, and how the parts work together, as far as a user needs it. |
| What this package provides | Always | All that an app gets: services, routes, commands, template layers and variables, cfg roots, tables, languages, and the classes that other code calls or extends. |
| What this package owns | Always | The decisions and invariants for which the package is the one authority, so that no other code makes them again. |
| What this package does not own | Always | The responsibilities that a reader could look for here, each with its owner. What nobody would look for here is left out. |
| Relationship to other CitOmni packages | When it requires, suggests or extends another package than citomni/kernel | The direction of each dependency, what it is used for, and what is missing without an optional one. |
| Requirements | Always | PHP, extensions and packages, "in the versions that `composer.json` requires", and what `composer.json` cannot state, such as the database server. |
| Installation | Always | Every step from an app without the package to one in which it works: Composer, scaffold files, the Registries of the package and of the packages it requires, the schema, secrets and directories. |
| Quick start | Always | The shortest complete path from there to a result that the reader can observe, with the expected output. |
| Sections of the package's own | When a subject needs one | One subject each, with a heading that names it. A concept comes before its use, and the use before its details. |
| Public API | When other code calls the package | The calls, the shapes of their results, and what they throw as far as a caller handles it. |
| Configuration | When the Registry ships a cfg baseline | The keys that an app has reason to override, the effect, and what an invalid value causes. |
| Errors and exceptions | When a caller or an operator must tell failures apart | Each failure, how it shows, and what it leaves changed. |
| Security | When the package handles untrusted input, secrets, personal data or access | The trust boundary: what the package validates, escapes or authorizes, and what the app must do. |
| Performance | When the package has a cost that the app can influence | The mechanisms, the measurements, and how the app lowers the cost. |
| Limitations | When a reader could expect more than the package does | Each limitation with its consequence, and the way around it when there is one. |
| Troubleshooting | When a symptom points away from its cause | A table of symptom, cause and remedy. |
| Testing | Always | The command, what the suites need, a link to `tests/README.md`, and how a working copy is tried in an app. |
| Internal structure | When the folders alone do not tell a contributor where a responsibility lies | What each part is responsible for. No file tree, which every new file makes false. |
| Coding & Documentation Conventions, License, Trademarks, Author | Always | The text of the [pattern](#pattern). |

- `---` separates the sections of the second level. Subsections use the third level.
- A heading is an address: Other repositories link to it. Search them for links before you rename one.
- A link to a document in `docs/` stands in the section whose subject the document deepens.
- A package that is no provider, such as a test tool, has no Registry. What it provides is its classes, and Installation has no Registry step.

## Before delivery

1. Carry out Installation and Quick start in an app that has never had the package, and compare the output with the README. Run every other command and example too. An app that is already set up hides a missing step.
2. Compare What this package provides with the Registry, `language/` and `sql/`, in both directions.
3. Follow every link, its anchor included.
4. Search the text for "should", "currently", "now", "new", "yet", "will", "future", "typically", "usually", "simply" and "just". Each hit has a reason, or it goes.
5. Ask of every statement which observation would refute it, and whether you have made that observation.
6. Say in the delivery what you did not run or could not check.

## Example

[`README.md`](README.md) of this package. Two parts of it are there because this repository is a guide tree, and no other package has them: the section The guide tree, and the table of files under Internal structure.

## Pattern

Placeholder names; replace them with the real ones, and leave out the sections whose condition does not hold.

````markdown
# Vendor Package

<What the package does, in one sentence.>

`vendor/package` <the problem, the approach and the boundary>.

---

## What this package is

<The terms with their definitions, and the model.>

---

## What this package provides

| Contribution | Name | Purpose |
|---|---|---|
| Service, HTTP and CLI | `articleFeed` | <...> |

[`src/Boot/Registry.php`](src/Boot/Registry.php) declares <...>.

---

## What this package owns

- **<A decision or an invariant, by name>.** <Its extent, and the class or table that has it.>

---

## What this package does not own

- **<A responsibility that a reader could look for here, by name>.** <Its owner, by name.>

---

## Requirements

- PHP and `citomni/kernel`, in the versions that `composer.json` requires

---

## Installation

1. Install the package:

   ```bash
   composer require vendor/package
   ```

2. Enable the Registry in `config/providers.php`:

   ```php
   \Vendor\Package\Boot\Registry::class,
   ```

---

## Quick start

<One complete example, and its output.>

---

## Testing

```bash
php tests/run.php
```

<What the suites need, such as a database server.> [`tests/README.md`](tests/README.md) has the rules.

---

## Coding & Documentation Conventions

The package follows the [CitOmni Coding & Documentation Conventions](https://github.com/citomni/docs/blob/main/contribute/CONVENTIONS.md) and the guide tree in [citomni/demo-provider](https://github.com/citomni/demo-provider).

---

## License

**Vendor Package** is open source under the **MIT License**. See [LICENSE](LICENSE) and [NOTICE](NOTICE).

---

## Trademarks

"CitOmni" and the CitOmni logo are trademarks of **Lars Grove Mortensen**. [TRADEMARKS.md](TRADEMARKS.md) names the policy for their use.

---

## Author

Developed by <the author, by name>. Copyright (c) <the year, in digits>-present <the rights holder, by name>.

---

<The closing line, when the Composer name starts with citomni/: CitOmni - low overhead, high performance, ready for anything.>
````

- GitHub leaves out a text that it can read as an HTML tag, such as `<Its owner.>`. Each text in angle brackets in the pattern has a character that no tag has at that place, such as a comma after a word, so one that you have forgotten shows on the page.
- The rights holder and the year are those of `LICENSE`.
- Every package whose Composer name starts with `citomni/` has the closing line, whatever its license. No other package has it.
- A proprietary package has this text under License instead:

  ```markdown
  **Vendor Package** is proprietary software of **<the rights holder, by name>**. All rights reserved. Use is subject to the terms in [LICENSE](LICENSE) and [NOTICE](NOTICE).
  ```
