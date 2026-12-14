# Plugins

Put plugins here, one folder per plugin. Pouch lists every folder with a `plugin.json` on the admin **Plugins** page,
where a store owner turns them on and fills in their settings. See [docs/PLUGINS.md](../docs/PLUGINS.md) for how
plugins work and how to write one.

Plugins aren't part of Pouch: each comes from its own repository, and this folder is ignored by git apart from this
file. For example, to add [ShipStation](https://github.com/kevinkaske/pouch_shipstation):

```sh
git clone https://github.com/kevinkaske/pouch_shipstation.git plugins/shipstation
```

The folder's name is the plugin's id (lowercase letters, numbers and dashes), so use the name the plugin asks for.

Plugins run with full access to your store. Only add plugins you trust.
