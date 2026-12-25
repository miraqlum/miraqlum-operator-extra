=== MiraQlum Operator Extra ===
Version: 1.1.5
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free add-on for MiraQlum Operator. Use your existing AI connection for supported WordPress maintenance and approved website code or services.

== Description ==

Choose which tasks your connected AI may perform from the MiraQlum > Extra settings in WordPress. Maintain supported plugins and themes or place approved code such as a verification tag, tracking pixel or chat widget. Your AI checks the capabilities of the installed plugins. Code placement depends on the provider, its native permissions and your active theme. Only approve code you trust, as JavaScript runs in visitors' browsers.

MiraQlum Operator works on its own for the tasks it already supports. The Extra add-on is free. Your existing MiraQlum service plan and usage terms still apply.

MiraQlum Operator on WordPress.org: https://wordpress.org/plugins/miraqlum-operator/
Operator website: https://operator.miraqlum.com/
Extra repository and guides: https://github.com/miraqlum/miraqlum-operator-extra
Latest Extra release: https://github.com/miraqlum/miraqlum-operator-extra/releases/latest

== Installation ==

Use a single-site WordPress installation with WordPress 6.9 or later and PHP 8.1 or later.

1. Install MiraQlum Operator from WordPress.org, activate it, and connect your site.
2. Download the installable ZIP from the latest official GitHub release at https://github.com/miraqlum/miraqlum-operator-extra/releases/latest
3. In Plugins > Add Plugin > Upload Plugin, select the ZIP, install it, then click Activate Plugin.
4. Choose tasks in MiraQlum > Extra and save your permissions. You can also find Settings on Extra's row in the Plugins list.
5. Continue in your existing AI conversation. Ask for the task and review the proposed change when prompted.

== Frequently Asked Questions ==

= How do I update Extra? =

WordPress checks the official GitHub release information and shows an available update under Plugins. If WordPress offers automatic updates for this plugin, you can choose to enable them.

= What does a successful code placement confirm? =

The native provider can confirm what it saved. The public page can be checked for the approved code when it is visible in the HTML. Deliveries, measurements or other business outcomes must be checked with the external service. Review your site's consent settings before enabling a new service.

= What if I disable or remove Extra? =

Clearing a permission and saving it, deactivating Extra, or removing it stops new tasks that require that access. Earlier plugin updates, installed software and code stored by another plugin remain on your site. Removing the plugin that owns a feature can affect its settings or its output.

== Magyar útmutató ==

Az Extra a MiraQlum Operator ingyenes kiegészítője. A WordPressben választhatod ki, mit bíznál az AI-ra. Aktiválás után nyisd meg a MiraQlum > Extra oldalt, jelöld be a kívánt feladatokat, és kattints az Engedélyek mentése gombra. A meglévő AI-beszélgetésben folytathatod a munkát.

Részletes magyar leírás: https://github.com/miraqlum/miraqlum-operator-extra/blob/main/README.hu.md

== Changelog ==

= 1.1.5 =
* The plugin details window in WordPress now opens and shows what Extra does, how to install it, what changed, its requirements and the download. Before this version it only said "Plugin not found."
* The Updates screen shows the Extra icon and whether the new version was tested with your WordPress.
* "Check again" on the Updates screen now looks for a new Extra version right away.
* Your AI can look up an installed plugin right after another plugin was updated or replaced. This could briefly stop with an identity error.

= 1.1.4 =
* An installed plugin can be looked up by its WordPress.org name when a single-file plugin is also installed. Updating, activating or removing it no longer stops with an identity error in that case.

= 1.1.3 =
* Update an installed plugin to the current verified WordPress.org release while retaining its activation state.
* Report the cause when a requested software change is refused before execution.

= 1.1.2 =
* First public release. Includes locally approved plugin and theme maintenance, website code and service integrations, and English and Hungarian settings.
* Opens Extra settings after a manual activation, and provides stable updates through WordPress from the official GitHub release.
