![MiraQlum Operator Extra, the free add-on for MiraQlum Operator](assets/miraqlum-operator-extra-cover.png)

# MiraQlum Operator Extra

[Magyar útmutató](README.hu.md)

MiraQlum Operator Extra is a free add-on for [MiraQlum Operator on WordPress.org](https://wordpress.org/plugins/miraqlum-operator/). It gives your connected AI permission to help with WordPress plugin and theme maintenance, website code and external services. You choose the tasks in WordPress and continue in the same AI conversation.

**[Download the installable ZIP for 1.1.2](https://github.com/miraqlum/miraqlum-operator-extra/releases/download/v1.1.2/miraqlum-operator-extra-1.1.2.zip)** · [Latest release](https://github.com/miraqlum/miraqlum-operator-extra/releases/latest) · [MiraQlum Operator website](https://operator.miraqlum.com/)

## What can I ask my AI to do?

- **Manage plugins and themes.** Ask for available updates, install a plugin or theme from the WordPress directory, activate an installed item, or remove one you no longer use. The task must be allowed for your WordPress account.
- **Add code and external services.** Ask to place a site verification tag, tracking pixel or chat widget. On a site with a compatible native plugin, your AI can inspect existing placements, add or change a snippet you approve, and disable or remove it later. The available positions depend on the plugin and theme. Review JavaScript carefully because it runs in your visitors’ browsers.

## Installation

Use a single-site WordPress installation with WordPress 6.9 or later and PHP 8.1 or later. First activate [MiraQlum Operator](https://wordpress.org/plugins/miraqlum-operator/) and connect the site. Extra uses that existing WordPress MCP connection, including when you use Operator through ChatGPT or Claude.

1. Download the **miraqlum-operator-extra-1.1.2.zip** release asset from the link above.
2. In your WordPress dashboard, open **Plugins → Add Plugin → Upload Plugin**. Select the ZIP, install it, then click **Activate Plugin**.
3. On the Extra settings page, select what your AI may do and click **Save permissions**. You can reopen this page under **MiraQlum → Extra** or through **Settings** on the plugin’s row.
4. Continue in your existing AI conversation. Ask for the task and review the proposed change when prompted.

## Questions

**Do I need Extra for every task?**  
Use the base Operator for tasks it already supports. Add Extra when you need one of its additional capabilities. The add-on is free. Your existing MiraQlum service plan and usage terms still apply.

**What if my site lacks a compatible plugin for code placement?**  
Tell your AI the task. It can check the site’s existing capabilities and explain what else is needed. A particular placement depends on the active theme and the provider’s settings and permissions. Confirm tracking and consent behavior with the services you use.

**How do I update Extra?**  
WordPress checks this repository’s stable release information and shows available updates under **Plugins**. You can also enable automatic updates there when WordPress offers the option.

**What happens if I change my mind?**  
Clear the permission and save, or deactivate Extra. Previously updated plugins, installed themes and code stored by another plugin stay on your site. Removing that other plugin can affect the features and data it owns.

[Release history](CHANGELOG.md) · [Official repository](https://github.com/miraqlum/miraqlum-operator-extra) · [Operator setup and product information](https://operator.miraqlum.com/)
