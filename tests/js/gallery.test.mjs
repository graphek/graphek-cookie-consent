/**
 * Unit tests for the template gallery data (Node's built-in test runner).
 */
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { test } from "node:test";

import {
	company,
	gallerySections,
	normalizeTemplates,
} from "../../src/admin/gallery.js";
import {
	brandIcon,
	initials,
	isLight,
} from "../../src/admin/service-icons.js";

const templates = {
	youtube: {
		name: "YouTube",
		provider: "Google Ireland Limited, Gordon House, Dublin",
		description: "Embedded videos",
		hosts: ["youtube.com"],
		group: "media",
	},
	matomo: {
		name: "Matomo",
		provider: "InnoCraft Ltd, New Zealand",
		description: "Statistics",
		hosts: ["matomo.cloud"],
		group: "analytics",
	},
};

const php = readFileSync(
	new URL("../../includes/Services/Templates.php", import.meta.url),
	"utf8",
);
const source = readFileSync(
	new URL("../../src/admin/service-icons.js", import.meta.url),
	"utf8",
);

test("filtered templates without id or with odd fields are usable", () => {
	const list = normalizeTemplates({
		custom: { name: 42, provider: null, group: "unknown" },
		broken: "not an object",
		empty: null,
	});

	assert.equal(list.length, 1);
	assert.deepEqual(
		{ ...list[0] },
		{
			id: "custom",
			name: "custom",
			provider: "",
			description: "",
			hosts: [],
			group: "tools",
		},
	);
	assert.deepEqual(normalizeTemplates(undefined), []);
});

test("sections follow the group order and drop empty groups", () => {
	const sections = gallerySections(templates, "");

	assert.deepEqual(
		sections.map((section) => section.id),
		["analytics", "media"],
	);
});

test("search matches all words in name, provider, description and hosts", () => {
	const ids = (query) =>
		gallerySections(templates, query).flatMap((section) =>
			section.templates.map((template) => template.id),
		);

	assert.deepEqual(ids("google video"), ["youtube"]);
	assert.deepEqual(ids("MATOMO.cloud"), ["matomo"]);
	assert.deepEqual(ids("google matomo"), []);
});

test("company is the part before the first comma", () => {
	assert.equal(
		company("Google Ireland Limited, Gordon House"),
		"Google Ireland Limited",
	);
	assert.equal(company(""), "");
});

test("every icon belongs to an existing template and has a color and a path", () => {
	const mapping = source.match(/const TEMPLATE_BRANDS = \{(.*?)\n\};/s)[1];
	const ids = [...mapping.matchAll(/^\t'?([a-z-]+)'?:/gm)].map((m) => m[1]);

	assert.ok(ids.length > 30);

	for (const id of ids) {
		assert.match(php, new RegExp(`^\\t\\t\\t'${id}' +=> `, "m"), id);
		assert.match(brandIcon(id)?.color ?? "", /^#[0-9a-f]{6}$/, id);
		assert.match(brandIcon(id).path, /^M[\d\sa-z.,-]+$/i, id);
	}
});

test("templates without a brand icon have none, also for names of object properties", () => {
	assert.equal(brandIcon("linkedin-insight"), null);
	assert.equal(brandIcon("constructor"), null);
});

test("light brand colors get a dark symbol", () => {
	assert.equal(isLight("#ffe01b"), true);
	assert.equal(isLight("#ff0000"), false);
	assert.equal(isLight("#000000"), false);
});

test("initials use the first two words", () => {
	assert.equal(initials("Microsoft Advertising (UET)"), "MA");
	assert.equal(initials("etracker"), "E");
	assert.equal(initials("Öffi-Karte"), "ÖK");
	assert.equal(initials("O\u0308ffi Karte"), "ÖK");
	assert.equal(initials("–"), "");
});
