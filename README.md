<p align="center"><a target="_blank" href="https://touroperator.solutions/plugins/wetu-content-importer/"><img src="https://ps.w.org/lsx-importer-for-wetu/assets/banner-1544x500.png" alt="Wetu Content Importer Extension"></a>
</p>

A WordPress plugin

The Wetu Content Importer plugin integrates the [Wetu Tour Operator](https://wetu.com/) system with the [Tour Operator](https://touroperator.solutions/) plugin, enabling you to import destinations, accommodations, and tours directly into your WordPress site. This ensures a cohesive and enriched travel content experience.

## Features

- **Seamless Integration:** Maps Wetu data to Tour Operator fields, ensuring consistency and accuracy.
- **Gutenberg-Ready:** Display imported itineraries using WordPress's block editor, improving layout flexibility.
- **Performance-Focused:** Utilizes background processing to handle large imports without timeouts or slowdowns.
- **Up-to-Date Compatibility:** Requires WP 6.7+ and PHP 8.0+, ensuring a modern, secure, and performant environment.

## Requirements

- **WordPress:** 6.7 or higher
- **PHP:** 8.0 or higher
- **Required Plugin:** [Tour Operator](https://wordpress.org/plugins/tour-operator/)

## Installation

1. Upload the plugin files to the `/wp-content/plugins/wetu-importer` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Configure the plugin through the WordPress admin interface.

## Features

- WordPress integration
- Easy to use interface
- Customizable settings
- Developer-friendly hooks and filters

## WP-CLI

Import or update one or more tours from WETU now, by tour post ID, WETU itinerary ID or itinerary link:

```bash
wp wetu sync 1234
wp wetu sync 0d114845-02a3-4d91-a8f3-f9ce6a5dd1e4
wp wetu sync https://wetu.com/Itinerary/Landing/0d114845-02a3-4d91-a8f3-f9ce6a5dd1e4 --queue
```

The automatic sync keeps a tour up to date only while it has one of the **Sync Tags** in WETU, so the command refuses an itinerary without one. Pass `--force` to import it once anyway; the next automatic sync then treats it as no longer in WETU. `--queue` queues the sync with Action Scheduler instead of running it now. Run `wp help wetu sync` for details.

## Requirements

- WordPress 5.0 or higher
- PHP 8.2 or higher

## Development

This plugin follows WordPress coding standards and best practices.

### Pre-commit hook

The repository includes a pre-commit hook in `.githooks/pre-commit` that scans staged changes for secrets with [gitleaks](https://github.com/gitleaks/gitleaks). It fails closed (blocks the commit) if gitleaks is not installed. Install gitleaks 8.30.1 or later, then enable the hook once per clone:

```bash
git config core.hooksPath .githooks
```

The gitleaks rules are in `.gitleaks.toml`, and `.github/workflows/gitleaks.yml` runs the same scans in CI.

### GitHub Copilot Integration

This repository is configured with GitHub Copilot support including:
- Custom prompts in `.github/prompts/`
- Instructions in `.github/instructions/`
- Agents in `.github/agents/`
- Chat modes in `.github/chatmodes/`

### File Structure

```
wetu-importer/
├── plugin.php
├── README.md
├── .github/
│   ├── prompts/
│   ├── instructions/
│   ├── agents/
│   └── chatmodes/
└── .vscode/
    └── settings.json
```

## Contributing

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Test thoroughly
5. Submit a pull request

## Support

For support and questions, please use the GitHub Issues tab.

## License

This plugin is licensed under the GPL v2 or later.

## Changelog

### 1.0.0
- Initial release

---

**Author:** Author
**Version:** 1.0.0

