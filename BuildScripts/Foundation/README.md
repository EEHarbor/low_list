This is a scoped copy of Low List 2.2.0's shipped Foundation 4.11.0 source and extraction stub. The pinned archive is from `dc80121cf9b0671b96c426802ae9fe171571ea36`; its original member digests, raw manifest modes, readonly permission projections, metadata, alias and signature are in `provenance.json`.

The shared upstream is `packettide/tools` at `11a2ebabc92280b424d7aac76e78ac689eb29df7`. All 21 ordinary members match its `foundation/_source/phar_contents` after the documented namespace, module, module-name, license and Foundation-version token replacements. `Version.php` contains generated JavaScript; the original embedded JavaScript is retained and independently hash-checked. `SerializedData.php` is an added native parser boundary, shared by cache/settings readers.

Rebuild from the repository root with a PHP 7.4-compatible binary:

```sh
"$PHP_BINARY" -d error_reporting=-1 -d display_errors=stderr -d display_startup_errors=1 -d phar.readonly=0 BuildScripts/Foundation/build.php
```

The builder follows upstream's source-to-PHAR and unique extraction-stub packaging. It checks the stub's actual byte offset, preserves SHA-1, alias, null metadata, uncompressed storage and original raw 0755/0644 member modes. The added helper uses 0755. Normal PHAR build timestamps may change. A newly built PHAR iterator can be empty before reopening, so member permissions and byte verification use the known source paths with indexed archive access. `PharFileInfo::getPerms()` removes write bits under `phar.readonly=1`; provenance records the actual manifest modes separately.

After changing the stub, retain its final CRLF and update `Extract_low_list::LEN` to its exact byte length before building. Run `tests/inventory.php` with the same strict startup flags to regenerate `tests/source-inventory.json`, then validate the actual rebuilt archive through the checked suite. `FoundationArtifactTest` checks all 23 member bytes, metadata, compression, permission projections, stub offset, signature and generated JavaScript. The archive and checked-in build sources are one review unit.
The final cache-creation helper and canonical direct-navigation method bodies are adapted from the independently reviewed Low Random commit `3e9f5d66cb03430156f9509dc24d58c8d0f9422f` (root author), preserving this add-on's breadcrumb literal. Actual Low List artifact regressions independently verify the native alias, permission and route contracts. No reviewer implementation was copied.

The native-argument lifetime correction is authored here: nested caller expressions use `SerializedData::decodeCarrier` and `decodeArgument` only on the native fallback branch. Opaque decoded operands remain sole temporaries passed to real native `unserialize`; they are never eagerly cast outside its frame. Original reporting scopes cover conversion, destruction and hydration, while the unchanged strict kernel still rejects unexpected diagnostics under `@`. The original Bridge/Conduit namespace hooks receive raw operands, and the first-binding registry remains a method-local static on the already-new final helper. No new method names are introduced on legacy extensible classes. Cross-campaign observations informed the contract; no other owner's lifetime implementation was copied.

String-offset writes retain the original value parameter until persistence and exception unwinding finish. The separately stored byte preserves temporary Stringable destructor ordering, completed writes and database/destructor exception chains. The seven public-API regressions cover temporary and borrowed values, successful writes, conversion exceptions, database exceptions and throwing destructors.

Array-offset normalization also uses a local assignment key, preserving the original public key visible to existing serialization hooks. The two original cache-directory `@mkdir` calls retain their separate native callsites and callback reporting scopes. The strict kernel still rejects caught diagnostics from either callback; no filesystem error-handler wrapper is added.

Only derived primitive keys and string bytes receive local storage. Raw `ArrayAccess` keys and values retain their original parameter ownership, including their release order relative to the hydrated root on successful writes and database exceptions.
