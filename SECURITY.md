# Security policy

## Reporting a vulnerability

**Please do not open a public issue, discussion or pull request for a security problem.**

Report it privately through GitHub: open the repository's [Security tab](https://github.com/zestry-dev/wp-toolkit/security) and choose **Report a vulnerability**. Only the maintainers can read the report, and the fix is prepared in a private fork until it is released.

A useful report includes:

- the release or commit you tested (`composer show zestry-dev/wp-toolkit`, or the `from` of the file in a plugin's `zestry.lock.json`);
- the module and file involved, such as `src/Modules/Ajax/` or a generated `wp zt make page` file;
- what an attacker needs first: logged out, a subscriber, an editor, an administrator;
- steps to reproduce, ideally a minimal plugin built with `wp zt init` and `wp zt add`;
- the impact you see, and a CVSS vector if you have one.

There is no guaranteed response time: we will reply as soon as we can. If the report has gone quiet, a reminder on it is welcome.

## Supported versions

Until 1.0, only the **latest release** receives security fixes. A fix ships as a new release, never as a change to a published tag.

| Version | Supported |
| --- | --- |
| Latest 0.x release | Yes |
| Older releases | No: update to the latest |

## Scope

**In scope**, because every plugin built with the toolkit carries it:

- the code `wp zt init`, `wp zt add` and `wp zt update` copy into a plugin, meaning everything under `src/Kernel/` and `src/Modules/`. In a plugin it lives in `lib/Core/`, under a `…\Core\` namespace;
- the order in which a route, ability, AJAX action or admin page handles a request. Any code that runs before the caller is authorized, including a rule's `check()`, counts, and so does a request that ends in a fatal error instead of a refusal;
- a security check that runs only in plugin debug mode. Turning debug mode off must never make a plugin less safe;
- the files `wp zt make` generates from `src/DevTools/stubs/`. A stub that writes a page without a capability check, or a route without a permission callback, is a vulnerability in every plugin that kept it;
- the `wp zt` commands themselves. They run only on a developer's machine, so they are rated by that: writing outside the plugin's directory, or running code a file in the plugin did not ask for;
- the release pipeline: the GitHub Actions workflows and anything that could change what Composer downloads for a tag.

**Out of scope:**

- a plugin's own code outside `lib/Core/`. Report that to the plugin's author;
- WordPress core, WP-CLI, `@wordpress/scripts` and other dependencies. Report those upstream, and tell us if the toolkit's use of one makes it worse;
- a plugin printing a value without escaping it, including an error message the toolkit returns. Such messages can quote what the caller sent;
- data sealed with WordPress's salts becoming unreadable after the salts change. That is by design and documented. Sealed data that can be read or forged without the salts is in scope;
- anything that already requires a capability WordPress treats as trusted with code, such as `unfiltered_html`, `edit_plugins` or `install_plugins`, or write access to the server's files;
- the documentation site, unless it serves something harmful.

**Found it in someone's plugin?** If the vulnerable code is under `lib/Core/`, it is ours and is likely in every plugin built with the toolkit, so report it here as well as to the plugin's author. We will coordinate with the author so their release can ship alongside ours.

## How we handle a report

1. We confirm the problem and agree a severity with you.
2. We fix it in a private fork and add a test that fails without the fix.
3. We publish a release and a [GitHub security advisory](https://github.com/zestry-dev/wp-toolkit/security/advisories). The advisory lists the affected releases, modules and files, and has a CVE. The GitHub Advisory Database picks it up, so `composer audit` reports it.
4. We credit you in the advisory, unless you would rather we didn't.

We aim to release a fix within **90 days** of the report, and sooner when the issue is being exploited. Please keep the details private until the advisory is published, or until 90 days have passed, whichever comes first. If we need longer, we will agree a date with you.

## How a fix reaches your plugin

The toolkit is copied into your plugin, so **a release does not reach your users on its own**. `composer audit` warns about the `zestry-dev/wp-toolkit` package you installed with `--dev`, but it cannot see the copy in `lib/Core/`. When an advisory affects a module you added:

```bash
composer update zestry-dev/wp-toolkit
wp zt update --dry-run
wp zt update
```

Then release a new version of your plugin.

`wp zt update` keeps every copied file you have edited. If the advisory lists a file it reports as `edited` or `conflict`, the fix is **not** in your copy until you merge it by hand or pass `--force`. `zestry.lock.json` records which release wrote each copied file, so you can check whether you are affected without diffing.

To hear about advisories, watch the repository on GitHub and choose **Custom → Security alerts**.

## Safe harbor

We will not take legal action against research done in good faith under this policy. That means testing only on sites you own or have permission to test, not accessing or keeping other people's data, and giving us reasonable time to fix the problem before you disclose it.
