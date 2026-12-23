1. Join `wt/sim` at `eeeace85`. `claude/intelligent-wright-6fygyy` at `f28e6fc6` has S16.3, S16.6 and S16.7 and lacks ten commits, from `920d1315` on: S16.4, S16.13 and small corrections. `git merge-tree` of it with `wt/int` at `af43daa3` finds no conflict.
2. Run the tests on the joined tree, not on `wt/sim` or the shared branch alone. There `LegalRuleRegistry.php` lacks the import of `RulePlace`, so any test that drafts a rule with a registration limit stops with an error. `wt/int` has it.
3. Run `premier:openapi`: three descriptions changed, so `OpenApiDocumentTest` is red until then. Run `premier:locale-manifest`: at least 22 new words of the phone are not in it.
4. Run the test files named in `reports/sim.md`. None of them has ever run as it stands, so expect some to need correcting.
5. No migration, no setting and no upgrade step.
6. Nobody has looked at a picture of the new parts, on either client: what a scenario does to sales, profit and what is left, scenarios beside each other, the payments above the cash-flow statement, "What to find out or do next" of a study, the form of a finding.
7. Eleven rows go from `partial` to `implemented`: R19.4, R19.5, R19.19, R20.4 to R20.8, R20.12, R20.13 and R20.16.
