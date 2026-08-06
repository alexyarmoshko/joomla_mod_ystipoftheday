# Reproducible packaging for mod_ystipoftheday: the ZIP bytes depend only on the
# packaged files and one timestamp, never on the machine that built it, so a release
# can be rebuilt from its tag and still hash to the sha256 its update descriptor
# claims. The workflow and its rationale are in README.md, section "Building".

SHELL := /bin/sh

EXT_NAME := mod_ystipoftheday
MANIFEST := mod_ystipoftheday.xml
GITHUB_OWNER := alexyarmoshko
GITHUB_REPO := joomla_mod_ystipoftheday

# One explicit list of what ships. Never a directory.
PACKAGE_FILES := \
	LICENSE \
	$(MANIFEST) \
	services/provider.php \
	src/Dispatcher/Dispatcher.php \
	src/Helper/TipsHelper.php \
	tmpl/default.php \
	language/en-GB/mod_ystipoftheday.ini \
	language/en-GB/mod_ystipoftheday.sys.ini \
	media/css/ystipoftheday.css \
	media/js/ystipoftheday.js \
	media/data/tips.sample.json

JZIP ?= tools/jzip.php
ZIP_LEVEL ?= 9
INSTALL_DIR ?= installation
BUILD_DIR ?= build

UPDATE_TEMPLATE := $(EXT_NAME).update.xml
SHA256_PLACEHOLDER := 0000000000000000000000000000000000000000000000000000000000000000

VERSION := $(shell awk -F'[<>]' '/<version>/{print $$3; exit}' $(MANIFEST))
ZIP_NAME := $(EXT_NAME)-v$(subst .,-,$(VERSION)).zip
RELEASE_STAGE := $(BUILD_DIR)/release
DEV_STAGE := $(BUILD_DIR)/dev
RELEASE_ZIP := $(INSTALL_DIR)/release/$(ZIP_NAME)
DEV_ZIP := $(INSTALL_DIR)/dev/$(ZIP_NAME)
UPDATE_ARTIFACT := $(INSTALL_DIR)/release/$(UPDATE_TEMPLATE)
DOWNLOAD_URL := https://github.com/$(GITHUB_OWNER)/$(GITHUB_REPO)/releases/download/$(VERSION)/$(ZIP_NAME)

# No Composer here: the harnesses are standalone and need only php and node.
# These are the repository's own gates, and `release` runs them before it tags -
# so they are `:=`, not `?=`: an environment variable of the same name must not be
# able to replace them silently. That also means they must be defined AFTER the
# variables they reference, since `:=` expands immediately.
DEPS_CMD ?= @echo "No dependencies to install - the test harnesses are standalone."
TEST_CMD := php tests/test_tipshelper.php && php tests/test_template.php && node tests/test_rotation.js
# $(JZIP) is linted although it does not ship: it is the packager, and a syntax
# error in it would otherwise surface only after `release` has created the tag.
LINT_CMD := set -e; \
	for f in $(filter %.php,$(PACKAGE_FILES)) $(wildcard tests/*.php) $(JZIP); do php -l "$$f" >/dev/null || exit 1; done; \
	for f in $(MANIFEST) $(UPDATE_TEMPLATE); do \
		php -r 'libxml_use_internal_errors(true); if (simplexml_load_file($$argv[1]) === false) { fwrite(STDERR, "FAIL: malformed XML in $$argv[1]\n"); exit(1); }' "$$f" || exit 1; \
	done; \
	node --check media/js/ystipoftheday.js; \
	echo "lint: ok"

sha256 = $$( { if command -v sha256sum >/dev/null 2>&1; then sha256sum "$(1)"; else shasum -a 256 "$(1)"; fi; } | awk '{print $$1}' | grep -Ex '[0-9a-f]{64}' )

# Package staging directory $(2) into $(1), stamping every entry with epoch $(3).
define package
	@set -e; \
	for f in $(PACKAGE_FILES); do \
		if [ ! -f "$(2)/$$f" ]; then \
			echo "FAIL: $$f is in PACKAGE_FILES but not in $(2)/ - the staged tree is incomplete"; \
			exit 1; \
		fi; \
	done; \
	archive="$$(pwd)/$(1).part"; stamp="$(3)"; \
	mkdir -p "$(dir $(1))"; \
	rm -f "$(1).part"; \
	if [ -f "$(JZIP)" ]; then \
		php "$(JZIP)" --level=$(ZIP_LEVEL) "$$archive" "$$stamp" "$(2)" $(PACKAGE_FILES) >/dev/null; \
		how="jzip level $(ZIP_LEVEL)"; \
	else \
		echo "WARNING: jzip not found at $(JZIP) - falling back to zip." >&2; \
		echo "WARNING: the package is NOT reproducible - zip stores this machine's mtimes and host metadata." >&2; \
		( cd "$(2)" && zip -q -X -$(ZIP_LEVEL) "$$archive" $(PACKAGE_FILES) ); \
		how="zip fallback"; \
	fi; \
	mv "$(1).part" "$(1)"; \
	sum="$(call sha256,$(1))"; \
	echo "$(1): $(words $(PACKAGE_FILES)) entries, $$(wc -c < "$(1)") bytes, $$how, sha256 $$sum"
endef

.PHONY: info deps test lint release dist_release dist_dev update_manifest clean

info:
	@echo "Extension:       $(EXT_NAME)"
	@echo "Version:         $(VERSION)"
	@echo "Source:          $(PACKAGE_FILES)"
	@echo "Release package: $(RELEASE_ZIP)"
	@echo "Dev package:     $(DEV_ZIP)"
	@echo "Update template: $(UPDATE_TEMPLATE)"
	@echo "Update artifact: $(UPDATE_ARTIFACT)"
	@echo "Download URL:    $(DOWNLOAD_URL)"
	@echo "Packager:        $(JZIP) (level $(ZIP_LEVEL))"

deps:
	$(DEPS_CMD)

test:
	$(TEST_CMD)

lint:
	@$(LINT_CMD)

release:
	@if [ -n "$$(git status --porcelain)" ]; then \
		echo "FAIL: working tree is dirty - commit or stash before tagging"; \
		git status --short; \
		exit 1; \
	fi
	@if git rev-parse -q --verify "refs/tags/$(VERSION)" >/dev/null; then \
		echo "FAIL: tag $(VERSION) already exists - bump <version> in $(MANIFEST)"; \
		exit 1; \
	fi
	$(MAKE) test
	$(MAKE) lint
	git tag "$(VERSION)"
	@echo "Tagged $(VERSION) - next: make dist_release"

dist_release:
	@if ! git rev-parse -q --verify "refs/tags/$(VERSION)" >/dev/null; then \
		echo "FAIL: no tag $(VERSION) - run 'make release' first"; \
		exit 1; \
	fi
	@rm -rf "$(RELEASE_STAGE)"
	@mkdir -p "$(RELEASE_STAGE)"
	@git -c core.autocrlf=false archive "$(VERSION)" | tar -x -C "$(RELEASE_STAGE)"
	@set -e; \
	exported="$$(awk -F'[<>]' '/<version>/{print $$3; exit}' "$(RELEASE_STAGE)/$(MANIFEST)")"; \
	if [ "$$exported" != "$(VERSION)" ]; then \
		echo "FAIL: tag $(VERSION) exports a manifest declaring $$exported"; \
		echo "      the ZIP name, download URL and checksum all come from the WORKING TREE manifest,"; \
		echo "      so packaging this would publish one version under another's name - move the tag"; \
		echo "      or fix <version> before rebuilding."; \
		exit 1; \
	fi
	$(call package,$(RELEASE_ZIP),$(RELEASE_STAGE),$$(git log -1 --format=%ct "$(VERSION)"))
	@rm -rf "$(RELEASE_STAGE)"
	$(MAKE) update_manifest

dist_dev:
	@rm -rf "$(DEV_STAGE)"
	@mkdir -p "$(DEV_STAGE)"
	@set -e; \
	for f in $(PACKAGE_FILES); do \
		mkdir -p "$(DEV_STAGE)/$$(dirname "$$f")"; \
		cp "$$f" "$(DEV_STAGE)/$$f"; \
	done
	@sed '/<updateservers>/,/<\/updateservers>/d' "$(DEV_STAGE)/$(MANIFEST)" > "$(DEV_STAGE)/manifest.tmp" \
		&& mv "$(DEV_STAGE)/manifest.tmp" "$(DEV_STAGE)/$(MANIFEST)"
	@if grep -q "updateservers" "$(DEV_STAGE)/$(MANIFEST)"; then \
		echo "FAIL: <updateservers> survived in the dev manifest"; \
		exit 1; \
	fi
	$(call package,$(DEV_ZIP),$(DEV_STAGE),$$(git log -1 --format=%ct))
	@rm -rf "$(DEV_STAGE)"

update_manifest:
	@set -e; \
	if [ "$$(grep -oF "<sha256>$(SHA256_PLACEHOLDER)</sha256>" "$(UPDATE_TEMPLATE)" | wc -l)" -ne 1 ]; then \
		echo "FAIL: $(UPDATE_TEMPLATE) is not a template - <sha256> must be the $(SHA256_PLACEHOLDER) placeholder"; \
		exit 1; \
	fi; \
	SHA256="$(call sha256,$(RELEASE_ZIP))"; \
	mkdir -p "$(dir $(UPDATE_ARTIFACT))"; \
	awk -v url="$(DOWNLOAD_URL)" -v sha="$$SHA256" '{ \
		if ($$0 ~ /<downloadurl[^>]*>[^<]+<\/downloadurl>/) { \
			sub(/<downloadurl[^>]*>[^<]+<\/downloadurl>/, "<downloadurl type=\"full\" format=\"zip\">" url "</downloadurl>"); \
		} else if ($$0 ~ /<sha256>[^<]+<\/sha256>/) { \
			sub(/<sha256>[^<]+<\/sha256>/, "<sha256>" sha "</sha256>"); \
		} \
		print; \
	}' "$(UPDATE_TEMPLATE)" > "$(UPDATE_ARTIFACT).part"; \
	mv "$(UPDATE_ARTIFACT).part" "$(UPDATE_ARTIFACT)"; \
	if [ "$$(grep -oF "<sha256>$$SHA256</sha256>" "$(UPDATE_ARTIFACT)" | wc -l)" -ne 1 ]; then \
		echo "FAIL: $(UPDATE_ARTIFACT) does not carry exactly one <sha256> for $(RELEASE_ZIP)"; \
		exit 1; \
	fi; \
	if [ "$$(grep -oF '<downloadurl type="full" format="zip">$(DOWNLOAD_URL)</downloadurl>' "$(UPDATE_ARTIFACT)" | wc -l)" -ne 1 ]; then \
		echo "FAIL: $(UPDATE_ARTIFACT) does not carry exactly one <downloadurl> for $(VERSION)"; \
		exit 1; \
	fi; \
	if [ "$$(grep -oF "<sha256>" "$(UPDATE_ARTIFACT)" | wc -l)" -ne 1 ] \
		|| [ "$$(grep -oF "<downloadurl" "$(UPDATE_ARTIFACT)" | wc -l)" -ne 1 ]; then \
		echo "FAIL: $(UPDATE_ARTIFACT) carries a second <sha256> or <downloadurl> this recipe did not write"; \
		exit 1; \
	fi; \
	if [ "$$(awk -F'[<>]' '/<version>/{print $$3; exit}' "$(UPDATE_ARTIFACT)")" != "$(VERSION)" ]; then \
		echo "FAIL: $(UPDATE_ARTIFACT) declares a version other than $(VERSION)"; \
		exit 1; \
	fi
	@echo "Wrote $(UPDATE_ARTIFACT)"

clean:
	@rm -rf "$(BUILD_DIR)" "$(INSTALL_DIR)/release" "$(INSTALL_DIR)/dev"
