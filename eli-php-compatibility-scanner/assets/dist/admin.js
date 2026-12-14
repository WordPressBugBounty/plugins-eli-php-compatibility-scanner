(function(jQuery) {
  "use strict";
  /**
     * PHP Compatibility Checker - Main Entry Point
     * 
     * This file initializes the application using the new class-based architecture.
     * It replaces the old monolithic admin.js file with a clean, modular approach.
     */  let app = null;
  jQuery(function($) {
    const config = typeof window !== "undefined" && window.PHPCompatChecker ? window.PHPCompatChecker : null;
    if (!config || !config.ajaxUrl || !config.nonce) {
      console.error("PHP Compatibility Checker: Missing required configuration");
      return;
    }
    initializeApp(config);
  });
  /**
     * Initialize the main application
     */  async function initializeApp(config) {
    try {
      const {App: App} = await Promise.resolve().then(function() {
        return App$1;
      });
      app = new App(config);
      if (typeof window !== "undefined") {
        window.PHPCompatCheckerApp = app;
      }
      await app.init();
      console.log("PHP Compatibility Checker application initialized successfully");
    } catch (error) {
      console.error("Failed to initialize PHP Compatibility Checker application:", error);
      showInitializationError(error);
    }
  }
  /**
     * Show initialization error in the UI
     */  function showInitializationError(error) {
    const $status = jQuery("#phpcompat-scan-status");
    const $button = jQuery("#phpcompat-start-scan");
    if ($status.length) {
      $status.text(`❌ Failed to initialize: ${error.message}`);
    }
    if ($button.length) {
      $button.prop("disabled", true);
    }
  }
  /**
     * Utility function to get the app instance (for debugging)
     */  function getApp() {
    return app;
  }
  /**
     * Utility function to check if app is ready
     */  function isAppReady() {
    return app && app.isReady();
  }
  if (typeof module !== "undefined" && module.exports) {
    module.exports = {
      initializeApp: initializeApp,
      getApp: getApp,
      isAppReady: isAppReady
    };
  }
  /**
     * App - Main application class that orchestrates all components
     */  class App {
    constructor(config) {
      this.config = config;
      this.ajaxClient = null;
      this.optionsManager = null;
      this.targetsManager = null;
      this.systemChecker = null;
      this.scanModes = null;
      this.scanManager = null;
      this.scanModePicker = null;
      this.uiManager = null;
      this.isInitialized = false;
    }
    /**
         * Initialize the application
         */    async init() {
      try {
        if (!this.validateConfig()) {
          throw new Error("Invalid configuration");
        }
        await this.initializeComponents();
        this.isInitialized = true;
        console.log("PHP Compatibility Checker initialized successfully");
      } catch (error) {
        console.error("Failed to initialize application:", error);
        this.showInitializationError(error);
      }
    }
    /**
         * Validate configuration
         */    validateConfig() {
      return this.config && this.config.ajaxUrl && this.config.nonce;
    }
    /**
         * Initialize all application components
         */    async initializeComponents() {
      this.ajaxClient = new ((await Promise.resolve().then(function() {
        return AjaxClient$1;
      })).AjaxClient)(this.config);
      this.optionsManager = new ((await Promise.resolve().then(function() {
        return OptionsManager$1;
      })).OptionsManager)(this.ajaxClient);
      this.targetsManager = new ((await Promise.resolve().then(function() {
        return TargetsManager$1;
      })).TargetsManager)(this.ajaxClient);
      this.systemChecker = new ((await Promise.resolve().then(function() {
        return SystemChecker$1;
      })).SystemChecker)(this.ajaxClient);
      this.scanModes = new ((await Promise.resolve().then(function() {
        return ScanModeRegistry$1;
      })).ScanModeRegistry);
      this.scanManager = new ((await Promise.resolve().then(function() {
        return ScanManager$1;
      })).ScanManager)(this.ajaxClient, this.optionsManager, this.targetsManager, this.systemChecker, this.scanModes);
      this.uiManager = new ((await Promise.resolve().then(function() {
        return UIManager$1;
      })).UIManager);
      const {Tooltip: Tooltip} = await Promise.resolve().then(function() {
        return Tooltip$1;
      });
      Tooltip.init();
      const {Modal: Modal} = await Promise.resolve().then(function() {
        return Modal$1;
      });
      if (typeof window !== "undefined") {
        window.PHPCompatModal = Modal;
        window.PHPCompatScanModes = this.scanModes;
        jQuery(document).trigger("phpcompat:modes-ready");
      }
      await this.optionsManager.init();
      await this.targetsManager.init();
      await this.systemChecker.init();
      this.scanManager.init();
      new ((await Promise.resolve().then(function() {
        return ScanPreselect$1;
      })).ScanPreselect)(this.targetsManager, this.scanManager, this.optionsManager).apply().catch(error => console.error("Scan preselect failed:", error));
      this.scanModePicker = new ((await Promise.resolve().then(function() {
        return ScanModePicker$1;
      })).ScanModePicker)(this.scanManager);
      this.scanModePicker.init();
    }
    /**
         * Show initialization error
         */    showInitializationError(error) {
      const errorMessage = `Failed to initialize PHP Compatibility Checker: ${error.message}`;
      console.error(errorMessage);
      jQuery(".phpcompat-sticky-controls").removeClass("is-checking").attr("aria-busy", "false");
      const $status = jQuery("#phpcompat-scan-status");
      if ($status.length) {
        $status.text(`❌ ${errorMessage}`);
      }
      const $button = jQuery("#phpcompat-start-scan");
      if ($button.length) {
        $button.prop("disabled", true);
      }
    }
    /**
         * Get AjaxClient instance
         */    getAjaxClient() {
      return this.ajaxClient;
    }
    /**
         * Get OptionsManager instance
         */    getOptionsManager() {
      return this.optionsManager;
    }
    /**
         * Get TargetsManager instance
         */    getTargetsManager() {
      return this.targetsManager;
    }
    /**
         * Get SystemChecker instance
         */    getSystemChecker() {
      return this.systemChecker;
    }
    /**
         * Get ScanManager instance
         */    getScanManager() {
      return this.scanManager;
    }
    /**
         * Get UIManager instance
         */    getUIManager() {
      return this.uiManager;
    }
    /**
         * Check if application is initialized
         */    isReady() {
      return this.isInitialized;
    }
    /**
         * Get application status
         */    getStatus() {
      if (!this.isInitialized) {
        return "Not initialized";
      }
      const systemReady = this.systemChecker ? this.systemChecker.isReady() : false;
      const scanning = this.scanManager ? this.scanManager.isCurrentlyScanning() : false;
      if (scanning) {
        return "Scanning in progress";
      } else if (systemReady) {
        return "Ready for scanning";
      } else {
        return "System not ready";
      }
    }
    /**
         * Refresh application state
         */    async refresh() {
      try {
        if (this.systemChecker) {
          await this.systemChecker.runPreflightCheck();
        }
        if (this.targetsManager) {
          await this.targetsManager.loadTargets();
        }
      } catch (error) {
        console.error("Failed to refresh application:", error);
      }
    }
    /**
         * Reset application state
         */    reset() {
      try {
        if (this.uiManager) {
          this.uiManager.clearScanResults();
        }
        if (this.targetsManager) {
          this.targetsManager.uncheckAllTargets();
        }
      } catch (error) {
        console.error("Failed to reset application:", error);
      }
    }
    /**
         * Destroy application and cleanup
         */    destroy() {
      try {
        if (this.scanManager && this.scanManager.isCurrentlyScanning()) {
          this.scanManager.stopScan();
        }
        this.isInitialized = false;
        console.log("PHP Compatibility Checker destroyed");
      } catch (error) {
        console.error("Error during application destruction:", error);
      }
    }
  }
  var App$1 =  Object.freeze({
    __proto__: null,
    App: App
  });
  /**
     * AjaxClient - Handles all AJAX communication with the WordPress backend
     */  class AjaxClient {
    constructor(config) {
      this.ajaxUrl = config.ajaxUrl;
      this.nonce = config.nonce;
    }
    /**
         * Make a POST request to the WordPress AJAX endpoint
         */    async post(action, data = {}) {
      const requestData = {
        action: action,
        nonce: this.nonce,
        ...data
      };
      try {
        const response = await fetch(this.ajaxUrl, {
          method: "POST",
          headers: {
            "Content-Type": "application/x-www-form-urlencoded"
          },
          body: new URLSearchParams(requestData)
        });
        if (!response.ok) {
          throw new Error(`HTTP error! status: ${response.status}`);
        }
        const result = await response.json();
        return result;
      } catch (error) {
        console.error("AJAX request failed:", error);
        throw error;
      }
    }
    /**
         * Load saved options from the backend
         */    async loadOptions() {
      return this.post("phpcompat_checker_load_options");
    }
    /**
         * Save options to the backend
         */    async saveOptions(options) {
      return this.post("phpcompat_checker_save_options", {
        report_mode: "detailed",
        ...options
      });
    }
    /**
         * Get system preflight check results. The server reuses its last Low
         * memory probe for an hour; force replaces it (Recheck).
         *
         * @param {boolean} [force]
         */    async preflightCheck(force = false) {
      return this.post("phpcompat_checker_preflight", force ? {
        force: "1"
      } : {});
    }
    /**
         * Get available scan targets (plugins and themes)
         */    async getTargets() {
      return this.post("phpcompat_checker_targets");
    }
    /**
         * Get scan progress information (starts a target's scan session).
         *
         * Fires phpcompat:progress-request with the POST fields before sending:
         * a general extension point where another script may add fields of its
         * own to the request.
         */    async getProgress(type, slug, batchSize, skipVendor, scanMode = "local", phpVersion = "") {
      const data = {
        type: type,
        slug: slug,
        batch_size: batchSize,
        skip_vendor: skipVendor ? "1" : "0",
        scan_mode: scanMode
      };
      if (phpVersion) {
        data.php_version = phpVersion;
      }
      try {
        jQuery(document).trigger("phpcompat:progress-request", [ data ]);
      } catch (error) {
        console.error("A phpcompat:progress-request listener failed:", error);
      }
      return this.post("phpcompat_checker_progress", data);
    }
    /**
         * Process a scan batch. Standard mode also sends the offset it wants to
         * start from; the server answers with next_offset.
         */    async processBatch(scanId, batchNumber, offset) {
      const data = {
        scan_id: scanId,
        batch_number: batchNumber
      };
      if (typeof offset === "number") {
        data.offset = offset;
      }
      return this.post("phpcompat_checker_process_batch", data);
    }
    /**
         * Stop an ongoing scan
         */    async stopScan() {
      return this.post("phpcompat_checker_stop_scan");
    }
  }
  var AjaxClient$1 =  Object.freeze({
    __proto__: null,
    AjaxClient: AjaxClient
  });
  /**
     * OptionsManager - Handles plugin options loading, saving, and management
     */  class OptionsManager {
    constructor(ajaxClient) {
      this.ajaxClient = ajaxClient;
      this.options = {
        batch_size: "50",
        php_version: "8.4",
        skip_vendor: true,
        scan_mode: "local"
      };
    }
    /**
         * Initialize options manager
         */    async init() {
      await this.loadOptions();
      this.bindEvents();
    }
    /**
         * Load saved options from the backend
         */    async loadOptions() {
      try {
        const response = await this.ajaxClient.loadOptions();
        if (response && response.success && response.data) {
          this.options = {
            batch_size: response.data.batch_size || "50",
            php_version: response.data.php_version || "8.4",
            skip_vendor: response.data.skip_vendor !== "0",
            scan_mode: response.data.scan_mode || "local"
          };
          this.updateUI();
        }
      } catch (error) {
        console.error("Failed to load options:", error);
      }
    }
    /**
         * Save options to the backend: only the named ones (all when omitted).
         *
         * The server stores only what it receives, so a page left open with
         * older values cannot overwrite an option changed since in another tab
         * or by a request still on its way.
         *
         * @param {string[]} [fields] Option names to save.
         */    async saveOptions(fields) {
      try {
        const all = {
          batch_size: this.options.batch_size,
          php_version: this.options.php_version,
          skip_vendor: this.options.skip_vendor ? "1" : "0",
          scan_mode: this.options.scan_mode
        };
        const options = {};
        (fields || Object.keys(all)).forEach(field => {
          if (Object.prototype.hasOwnProperty.call(all, field)) {
            options[field] = all[field];
          }
        });
        await this.ajaxClient.saveOptions(options);
      } catch (error) {
        console.error("Failed to save options:", error);
      }
    }
    /**
         * Update the UI to reflect current options
         */    updateUI() {
      const $batchSize = jQuery("#batch-size");
      const $phpVersion = jQuery("#php-version");
      const $skipVendor = jQuery("#skip-vendor");
      if ($batchSize.length) $batchSize.val(this.options.batch_size);
      if ($phpVersion.length) $phpVersion.val(this.options.php_version);
      if ($skipVendor.length) $skipVendor.prop("checked", this.options.skip_vendor);
    }
    /**
         * Bind event handlers for option changes
         */    bindEvents() {
      jQuery("#batch-size").on("change", e => {
        this.options.batch_size = e.target.value;
        this.saveOptions([ "batch_size" ]);
      });
      jQuery("#php-version").on("change", e => {
        this.options.php_version = e.target.value;
        this.saveOptions([ "php_version" ]);
      });
      jQuery("#skip-vendor").on("change", e => {
        this.options.skip_vendor = e.target.checked;
        this.saveOptions([ "skip_vendor" ]);
      });
    }
    /**
         * Get current options
         */    getOptions() {
      return {
        ...this.options
      };
    }
    /**
         * Get batch size
         */    getBatchSize() {
      return parseInt(this.options.batch_size, 10) || 50;
    }
    /**
         * Get PHP version
         */    getPhpVersion() {
      return this.options.php_version;
    }
    /**
         * Select a target PHP version for this page: the value the next scan
         * uses and the one #php-version shows. Saved only when persist is true,
         * so a preselect from a link never changes the stored option.
         *
         * Never triggers the select's change event: its handler saves.
         *
         * @param {string}  version One of #php-version's option values.
         * @param {boolean} persist Save it as the user's choice.
         * @returns {boolean} Whether the version is offered and was applied.
         */    setPhpVersion(version, persist = false) {
      const $phpVersion = jQuery("#php-version");
      const value = String(version || "");
      const offered = $phpVersion.find("option").toArray().some(option => option.value === value);
      if (!value || !offered) {
        return false;
      }
      this.options.php_version = value;
      $phpVersion.val(value);
      if (persist) {
        this.saveOptions([ "php_version" ]);
      }
      return true;
    }
    /**
         * Get skip vendor setting
         */    getSkipVendor() {
      return this.options.skip_vendor;
    }
    /**
         * Get the persisted scan mode. The core stores 'local' or 'standard';
         * an add-on may store its own. Whether it can run here is decided by
         * ScanManager.restoreScanMode() after the system check.
         */    getScanMode() {
      return this.options.scan_mode || "local";
    }
    /**
         * Persist the scan mode. The mode buttons/hidden input are owned by
         * ScanManager; this only stores the value server-side alongside the other
         * options so it survives a reload the same way they do.
         */    setScanMode(mode) {
      if (mode === this.options.scan_mode) {
        return;
      }
      this.options.scan_mode = mode;
      this.saveOptions([ "scan_mode" ]);
    }
  }
  var OptionsManager$1 =  Object.freeze({
    __proto__: null,
    OptionsManager: OptionsManager
  });
  /**
     * TargetsManager - Handles loading and managing scan targets (plugins and themes)
     */  class TargetsManager {
    constructor(ajaxClient) {
      this.ajaxClient = ajaxClient;
      this.targets = {
        plugins: [],
        themes: []
      };
    }
    /**
         * Initialize targets manager
         */    async init() {
      await this.loadTargets();
      this.bindEvents();
      this.updateOverviewDisplay();
    }
    /**
         * Load available scan targets from the backend
         */    async loadTargets() {
      try {
        const $targets = jQuery("#phpcompat-targets");
        $targets.html('<div class="phpcompat-loader">Loading targets...</div>');
        const response = await this.ajaxClient.getTargets();
        if (response && response.success && response.data) {
          this.targets = {
            plugins: response.data.plugins || [],
            themes: response.data.themes || []
          };
          this.renderTargets();
        }
      } catch (error) {
        console.error("Failed to load targets:", error);
        jQuery("#phpcompat-targets").html('<div class="phpcompat-error">Failed to load targets</div>');
      }
    }
    /**
         * Render targets in the UI
         */    renderTargets() {
      const $targets = jQuery("#phpcompat-targets");
      let html = "";
      if (this.targets.plugins.length > 0) {
        html += '<div class="phpcompat-target-group"><strong>Plugins</strong></div>';
        this.targets.plugins.forEach(plugin => {
          html += this.renderTargetItem(plugin, "plugin");
        });
      }
      if (this.targets.themes.length > 0) {
        html += '<div class="phpcompat-target-group"><strong>Themes</strong></div>';
        this.targets.themes.forEach(theme => {
          html += this.renderTargetItem(theme, "theme");
        });
      }
      $targets.html(html);
    }
    /**
         * Render a single target item
         */    renderTargetItem(item, type) {
      const escapedSlug = item.slug.replace(/"/g, "&quot;");
      const escapedName = jQuery("<div/>").text(item.name).html();
      const activeBadge = item.active ? ' <span class="phpcompat-target-active">Active</span>' : "";
      const activeAttr = item.active ? ' data-active="1"' : "";
      return `<label class="phpcompat-target-item" data-name="${escapedName.replace(/"/g, "&quot;")}"${activeAttr}>\n            <input type="checkbox" class="phpcompat-target" data-type="${type}" data-slug="${escapedSlug}"> \n            ${escapedName}${activeBadge}\n        </label>`;
    }
    /**
         * Bind event handlers for target interactions
         */    bindEvents() {
      jQuery(document).on("change", ".phpcompat-target", () => {
        this.updateOverviewDisplay();
      });
      jQuery("#phpcompat-select-all").on("click", () => {
        const $all = jQuery(".phpcompat-target");
        const allChecked = $all.length > 0 && $all.length === $all.filter(":checked").length;
        $all.prop("checked", !allChecked);
        this.updateOverviewDisplay();
      });
      jQuery("#phpcompat-select-active").on("click", () => {
        jQuery(".phpcompat-target").prop("checked", false);
        jQuery('.phpcompat-target-item[data-active="1"]').find(".phpcompat-target").prop("checked", true);
        this.updateOverviewDisplay();
      });
      jQuery(document).on("click", ".phpcompat-overview-tag", function() {
        const slug = jQuery(this).data("slug");
        const type = jQuery(this).data("type");
        const $target = jQuery(`.phpcompat-target[data-slug="${slug}"][data-type="${type}"]`).closest(".phpcompat-target-item");
        if (!$target.length) return;
        const adminBarHeight = jQuery("#wpadminbar").outerHeight() || 32;
        const $sticky = jQuery(".phpcompat-sticky-controls");
        const offset = adminBarHeight + ($sticky.hasClass("pinned") ? $sticky.outerHeight() + 10 : 10);
        jQuery("html, body").animate({
          scrollTop: $target.offset().top - offset
        }, 400);
        $target.addClass("phpcompat-highlight");
        setTimeout(() => $target.removeClass("phpcompat-highlight"), 1500);
      });
    }
    /**
         * Build a unique key for a target
         */    _targetKey(type, slug) {
      return `${type}--${slug}`;
    }
    /**
         * Update the unified overview display.
         * Shows every selected target as a tag whose appearance reflects its scan state.
         * Previously completed scan results are preserved across re-renders.
         */    updateOverviewDisplay() {
      const $list = jQuery("#phpcompat-overview-list");
      const $selected = jQuery(".phpcompat-target:checked");
      if ($selected.length === 0) {
        const $tags = $list.find(".phpcompat-overview-tag");
        if ($tags.filter(".resuming").length === 0) {
          $list.html('<span class="phpcompat-overview-empty">No targets selected</span>');
        } else {
          $tags.not(".resuming").remove();
        }
        return;
      }
      const existing = {};
      $list.find(".phpcompat-overview-tag").each(function() {
        existing[jQuery(this).data("key")] = jQuery(this);
      });
      const $newTags = [];
      const newKeys = new Set;
      $selected.each((_, el) => {
        const $el = jQuery(el);
        const type = $el.data("type");
        const slug = $el.data("slug");
        const key = `${type}--${slug}`;
        const name = $el.closest(".phpcompat-target-item").data("name") || $el.closest(".phpcompat-target-item").text().trim();
        newKeys.add(key);
        if (existing[key]) {
          return;
        }
        const $tag = jQuery('<span class="phpcompat-overview-tag pending"></span>').attr({
          "data-key": key,
          "data-type": type,
          "data-slug": slug
        });
        this._renderTag($tag, name);
        $newTags.push($tag);
      });
      for (const key in existing) {
        if (!newKeys.has(key) && !existing[key].hasClass("resuming")) {
          existing[key].remove();
        }
      }
      if ($newTags.length) {
        $list.find(".phpcompat-overview-empty").remove();
        $list.append($newTags);
      }
      if ($list.find(".phpcompat-overview-tag").length === 0) {
        $list.html('<span class="phpcompat-overview-empty">No targets selected</span>');
      }
    }
    /**
         * Mark a target as currently scanning (blue + spinner)
         */    setTargetScanning(type, slug) {
      const key = this._targetKey(type, slug);
      const $tag = jQuery(`#phpcompat-overview-list .phpcompat-overview-tag[data-key="${key}"]`);
      if (!$tag.length) return;
      $tag.removeClass("pending success errors warnings resuming failed").addClass("scanning");
      const name = $tag.find(".phpcompat-overview-tag-name").text();
      this._renderTag($tag, name, {
        spinner: true
      });
    }
    /**
         * Mark a target scan as complete.
         * @param {string} type - 'plugin' or 'theme'
         * @param {string} slug
         * @param {number} totalErrors
         * @param {number} totalWarnings
         * @param {number} [skippedCount] - files that could not be scanned
         *   (Standard mode). A target with skipped files is never shown clean:
         *   the skipped file is the one most likely to hold the problem.
         */    setTargetComplete(type, slug, totalErrors, totalWarnings, skippedCount = 0) {
      const notScanned = skippedCount > 0 ? `${skippedCount} file${skippedCount > 1 ? "s" : ""} not scanned` : "";
      if (totalErrors <= 0 && totalWarnings <= 0 && notScanned) {
        this.setTargetFailed(type, slug, notScanned);
        return;
      }
      const key = this._targetKey(type, slug);
      const $tag = jQuery(`#phpcompat-overview-list .phpcompat-overview-tag[data-key="${key}"]`);
      if (!$tag.length) return;
      $tag.removeClass("pending scanning resuming failed");
      const name = $tag.find(".phpcompat-overview-tag-name").text();
      let stateClass, icon, detail;
      if (totalErrors > 0) {
        stateClass = "errors";
        icon = "no-alt";
        detail = `${totalErrors} error${totalErrors > 1 ? "s" : ""}`;
        if (totalWarnings > 0) {
          detail += `, ${totalWarnings} warning${totalWarnings > 1 ? "s" : ""}`;
        }
      } else if (totalWarnings > 0) {
        stateClass = "warnings";
        icon = "warning";
        detail = `${totalWarnings} warning${totalWarnings > 1 ? "s" : ""}`;
      } else {
        stateClass = "success";
        icon = "yes";
        detail = "No issues";
      }
      if (notScanned) {
        detail += `, ${notScanned}`;
      }
      $tag.addClass(stateClass);
      this._renderTag($tag, name, {
        icon: icon,
        detail: detail
      });
    }
    /**
         * Mark a target scan as failed (did not complete). Clears the scanning
         * spinner so the tag doesn't spin forever on an AJAX/batch failure.
         * @param {string} type - 'plugin' or 'theme'
         * @param {string} slug
         * @param {string} [detail] - short reason shown in the tag
         */    setTargetFailed(type, slug, detail = "Scan failed") {
      const key = this._targetKey(type, slug);
      const $tag = jQuery(`#phpcompat-overview-list .phpcompat-overview-tag[data-key="${key}"]`);
      if (!$tag.length) return;
      $tag.removeClass("pending scanning success errors warnings resuming").addClass("failed");
      const name = $tag.find(".phpcompat-overview-tag-name").text();
      this._renderTag($tag, name, {
        icon: "warning",
        detail: detail
      });
    }
    /**
         * Fill an overview tag: name, then an optional detail line (state icon
         * in its own disc + text), then an optional spinner. Every value goes in
         * through .text(), never as HTML: the name is read back from the page.
         * @param {jQuery} $tag
         * @param {string} name
         * @param {Object} [parts]
         * @param {string} [parts.icon] Dashicon name without the prefix ('yes', 'warning', 'no-alt').
         * @param {string} [parts.detail]
         * @param {boolean} [parts.spinner]
         */    _renderTag($tag, name, {icon: icon = "", detail: detail = "", spinner: spinner = false} = {}) {
      $tag.empty();
      jQuery('<span class="phpcompat-overview-tag-name"></span>').text(name).appendTo($tag);
      if (detail) {
        const $detail = jQuery('<span class="phpcompat-overview-tag-detail"></span>').appendTo($tag);
        if (icon) {
          const $glyph = jQuery('<span class="dashicons"></span>').addClass(`dashicons-${icon}`);
          $detail.append(jQuery('<span class="phpcompat-overview-tag-icon" aria-hidden="true"></span>').append($glyph), document.createTextNode(` ${detail}`));
        } else {
          $detail.text(detail);
        }
      }
      if (spinner) {
        jQuery('<span class="phpcompat-spinner"></span>').appendTo($tag);
      }
    }
    /**
         * Mark a target as resuming a scan that survived a page reload
         * (#137). Unlike the other state setters, a resumed target may not be a
         * checked box on this load, so its overview tag might not exist yet —
         * create it when absent so the "Resuming…" badge always shows.
         *
         * name comes from the server-side scan registry, so it's injected via
         * .text() (never HTML) to stay XSS-safe.
         * @param {string} type - 'plugin' or 'theme'
         * @param {string} slug
         * @param {string} name - display name from the registry entry
         */    setTargetResuming(type, slug, name) {
      const key = this._targetKey(type, slug);
      const $list = jQuery("#phpcompat-overview-list");
      let $tag = $list.find(`.phpcompat-overview-tag[data-key="${key}"]`);
      if (!$tag.length) {
        $list.find(".phpcompat-overview-empty").remove();
        $tag = jQuery('<span class="phpcompat-overview-tag"></span>').attr("data-key", key).attr("data-type", type).attr("data-slug", slug).appendTo($list);
      }
      const displayName = name || $tag.find(".phpcompat-overview-tag-name").text();
      $tag.removeClass("pending scanning success errors warnings failed").addClass("resuming");
      this._renderTag($tag, displayName, {
        detail: "Resuming…",
        spinner: true
      });
    }
    /**
         * Get selected targets
         */    getSelectedTargets() {
      const $items = jQuery(".phpcompat-target:checked");
      return $items.toArray().map(item => {
        const $item = jQuery(item);
        const $label = $item.closest(".phpcompat-target-item");
        return {
          element: item,
          type: $item.data("type"),
          slug: $item.data("slug"),
          name: $label.data("name") || $label.text().trim()
        };
      });
    }
    /**
         * Check if any targets are selected
         */    hasSelectedTargets() {
      return jQuery(".phpcompat-target:checked").length > 0;
    }
    /**
         * Uncheck all selected targets
         */    uncheckAllTargets() {
      jQuery(".phpcompat-target:checked").prop("checked", false);
      this.updateOverviewDisplay();
    }
  }
  var TargetsManager$1 =  Object.freeze({
    __proto__: null,
    TargetsManager: TargetsManager
  });
  /**
     * SystemChecker - Handles system preflight checks and validation
     */  class SystemChecker {
    constructor(ajaxClient) {
      this.ajaxClient = ajaxClient;
      this.isSystemReady = false;
      this.modes = {};
      this.recommended = "";
    }
    /**
         * Initialize system checker
         */    async init() {
      await this.runPreflightCheck();
    }
    /**
         * Run system preflight check
         *
         * @param {boolean} [force] Replace the server's cached probe (Recheck).
         */    async runPreflightCheck(force = false) {
      try {
        const $sys = jQuery("#phpcompat-system-check");
        const $button = jQuery("#phpcompat-start-scan");
        const $status = jQuery("#phpcompat-scan-status");
        const $help = jQuery("#phpcompat-system-help");
        const response = await this.ajaxClient.preflightCheck(force);
        const ok = response && response.success;
        const data = response && response.data ? response.data : {};
        this.modes = data.modes && typeof data.modes === "object" ? data.modes : {};
        this.recommended = typeof data.recommended === "string" ? data.recommended : "";
        const lines = [];
        lines.push(`${data.execEnabled ? "✅" : "❌"} exec() ${data.execEnabled ? "enabled" : "disabled"}`);
        lines.push(`${data.phpBinaryExists ? "✅" : "❌"} PHP binary: ${data.phpBinary || "(unknown)"}`);
        lines.push(`${data.phpcsExists ? "✅" : "❌"} phpcs: ${data.phpcsPath || "(unknown)"}`);
        if (data.phpcsVersionOutput) {
          lines.push(`Version: ${data.phpcsVersionOutput}`);
        }
        if (data.messages && data.messages.length) {
          lines.push(...data.messages);
        }
        $sys.text(lines.join("\n"));
        if (ok) {
          $button.prop("disabled", false);
          $help.prop("hidden", true);
          this.isSystemReady = true;
        } else {
          $button.prop("disabled", true);
          $status.text("System check failed");
          $help.prop("hidden", false);
          this.isSystemReady = false;
        }
      } catch (error) {
        console.error("System check failed:", error);
        this.modes = {};
        this.recommended = "";
        jQuery("#phpcompat-system-check").text("System check failed to run");
        jQuery("#phpcompat-start-scan").prop("disabled", true);
        jQuery("#phpcompat-system-help").prop("hidden", false);
        this.isSystemReady = false;
      } finally {
        this.revealScanOptions();
      }
    }
    /**
         * Swap the Scan Options skeleton for the real controls. Runs on both the
         * success and failure paths: a failed check still needs its options
         * visible, so the user can see what was configured alongside the help
         * block explaining why scanning is unavailable.
         */    revealScanOptions() {
      jQuery(".phpcompat-sticky-controls").removeClass("is-checking").attr("aria-busy", "false");
    }
    /**
         * Check if system is ready for scanning — at least one core mode can run
         */    isReady() {
      return this.isSystemReady;
    }
    /**
         * Whether a core mode ('local' or 'standard') can run on this server
         */    isModeAvailable(mode) {
      return !!(this.modes[mode] && this.modes[mode].available);
    }
    /**
         * Why a core mode cannot run, or '' when it can
         */    getModeReason(mode) {
      return this.modes[mode] && this.modes[mode].reason ? String(this.modes[mode].reason) : "";
    }
    /**
         * The core mode to select when the stored one cannot run, or ''
         */    getRecommendedMode() {
      return this.isModeAvailable(this.recommended) ? this.recommended : "";
    }
    /**
         * Get system status message
         */    getStatusMessage() {
      if (this.isSystemReady) {
        return "System ready for scanning";
      } else {
        return "System check failed";
      }
    }
  }
  var SystemChecker$1 =  Object.freeze({
    __proto__: null,
    SystemChecker: SystemChecker
  });
  /**
     * ScanModeRegistry - Extension point for alternative scan modes.
     *
     * The core plugin scans locally and registers nothing here. An add-on that
     * can scan some other way registers a handler under its own id, and
     * ScanManager dispatches to it when that mode is selected.
     *
     * A handler is any object exposing:
     *
     *     run(ctx) -> Promise
     *
     * where ctx is { targets, phpVersion, targetsManager, shouldContinue,
     * skipVendor }. The handler owns everything about its own transport; the
     * core knows only that it returns a promise and that shouldContinue() goes
     * false when the user stops the scan.
     *
     * Exposed as window.PHPCompatScanModes by App.initializeComponents(), which
     * then fires `phpcompat:modes-ready` on document so an add-on bundle that
     * loaded first can register once the registry exists.
     */  class ScanModeRegistry {
    constructor() {
      this.modes = new Map;
    }
    /**
         * Register a handler under an id.
         *
         * @param {string} id      Mode identifier, e.g. the value stored in the
         *                         scan-mode input.
         * @param {Object} handler Object exposing run(ctx).
         */    register(id, handler) {
      if (!id || !handler || typeof handler.run !== "function") {
        return;
      }
      this.modes.set(id, handler);
    }
    /**
         * @param {string} id Mode identifier.
         * @returns {boolean}
         */    has(id) {
      return this.modes.has(id);
    }
    /**
         * @param {string} id Mode identifier.
         * @returns {Object|null}
         */    get(id) {
      return this.modes.get(id) || null;
    }
    /**
         * Registered mode ids, for diagnostics and tests.
         *
         * @returns {string[]}
         */    ids() {
      return Array.from(this.modes.keys());
    }
  }
  var ScanModeRegistry$1 =  Object.freeze({
    __proto__: null,
    ScanModeRegistry: ScanModeRegistry
  });
  /**
     * Static API, DOM built lazily on first show():
     *   Modal.show({ title, message, content, tone, size, actions, dismissible })
     *   Modal.hide()
     *
     * tone: 'success' | 'error' | 'info'
     * size: 'wide' for bodies laid out as cards (the scan-mode popup); omitted
     *       keeps the default 420px dialog.
     *
     * `message` renders as plain text. `content` takes a pre-built DOM fragment
     * (jQuery object, Element, or DocumentFragment) for rich bodies with nested
     * elements, and wins over `message` when both are given. Never pass an HTML
     * string built from server data — build nodes and .text() the values instead.
     *
     * show() returns a Promise resolving to the chosen action's `value`, or null
     * when the modal is dismissed (Escape, backdrop click, or the default OK
     * button). With no `actions` the behaviour is the legacy one: a single OK
     * button that closes.
     *
     * Exposed as window.PHPCompatModal by App.initializeComponents() so add-on
     * bundles (separate, unbuilt IIFEs) can reuse it.
     */  const TONES = [ "success", "error", "info" ];
  class Modal {
    /**
         * Show the modal. Repeated calls reuse the same DOM nodes.
         *
         * `actions` entries: { label, value, tone?: 'primary'|'secondary', disabled?: boolean }.
         * Each button carries `data-action-value` so callers can toggle its state
         * (e.g. enable a confirm button once a checkbox in `content` is ticked).
         *
         * `dismissible: false` suppresses Escape, backdrop-click, and the default
         * OK button's close, and keeps Tab cycling inside the dialog. With
         * `actions` supplied the only exits are those buttons; without them the
         * default OK button still renders but no longer closes, so pair
         * `dismissible: false` with `actions`.
         *
         * @param {{title?: string, message?: string, content?: (object|Element|DocumentFragment), tone?: string, size?: string, actions?: object[], dismissible?: boolean}} options
         * @return {Promise<*>} The chosen action's `value`, or null on dismissal.
         */
    static show(options = {}) {
      const tone = TONES.includes(options.tone) ? options.tone : "info";
      const $overlay = Modal.ensureDom();
      Modal.settle(null);
      Modal.dismissible = options.dismissible !== false;
      $overlay.find(".phpcompat-modal").removeClass(TONES.map(t => `phpcompat-modal--${t}`).join(" ")).addClass(`phpcompat-modal--${tone}`).toggleClass("phpcompat-modal--wide", options.size === "wide");
      $overlay.find(".phpcompat-modal-title").text(options.title || "");
      const $body = $overlay.find(".phpcompat-modal-message").empty();
      if (options.content && typeof options.content !== "string") {
        $body.append(options.content);
      } else {
        $body.text(options.message || "");
      }
      Modal.renderActions($overlay, options.actions);
      const promise = new Promise(resolve => {
        Modal.pendingResolve = resolve;
      });
      Modal.previousFocus = document.activeElement;
      $overlay.show();
      const $buttons = $overlay.find(".phpcompat-modal-actions button");
      const $focusable = $buttons.not(":disabled").first();
      ($focusable.length ? $focusable : $buttons.first()).trigger("focus");
      return promise;
    }
    /**
         * Rebuild the actions row for this show(). With no `actions` the legacy
         * single OK button (carrying .phpcompat-modal-close) is rendered, so the
         * delegated close handler keeps working unchanged.
         *
         * @param {object}   $overlay
         * @param {object[]} [actions]
         */    static renderActions($overlay, actions) {
      const $row = $overlay.find(".phpcompat-modal-actions").empty();
      if (!Array.isArray(actions) || !actions.length) {
        $row.append(jQuery("<button/>", {
          type: "button",
          class: "button button-primary phpcompat-modal-close",
          text: "OK"
        }));
        return;
      }
      actions.forEach(action => {
        const isPrimary = action.tone !== "secondary";
        const $button = jQuery("<button/>", {
          type: "button",
          class: `button ${isPrimary ? "button-primary" : "button-secondary"} phpcompat-modal-action`,
          text: action.label || ""
        });
        $button.attr("data-action-value", String(action.value));
        if (action.disabled) {
          $button.prop("disabled", true);
        }
        $button.on("click", () => Modal.settle(action.value, true));
        $row.append($button);
      });
    }
    /**
         * Resolve the pending show() promise, optionally hiding first.
         *
         * The resolver is cleared before hide() runs so hide()'s own settle(null)
         * can't beat an action's value to the resolution.
         *
         * @param {*}       value
         * @param {boolean} [close] Hide the modal as part of settling.
         */    static settle(value, close = false) {
      const resolve = Modal.pendingResolve;
      Modal.pendingResolve = null;
      if (close) {
        Modal.hide();
      }
      if (resolve) {
        resolve(value);
      }
    }
    /**
         * Hide the modal and restore focus to the element that had it. A pending
         * show() promise resolves to null — dismissal chose nothing.
         */    static hide() {
      const $overlay = jQuery("#phpcompat-modal-overlay");
      if (!$overlay.length) {
        return;
      }
      $overlay.hide();
      if (Modal.previousFocus && typeof Modal.previousFocus.focus === "function") {
        Modal.previousFocus.focus();
      }
      Modal.previousFocus = null;
      Modal.settle(null);
    }
    /**
         * Keep Tab cycling inside the dialog. Called only while the modal is
         * non-dismissible, where letting focus reach the page behind would let the
         * user act on a screen the dialog is meant to be blocking.
         *
         * @param {object} $overlay
         * @param {object} event    The keydown event.
         */    static trapTab($overlay, event) {
      const focusable = $overlay.find("a[href], button, input, select, textarea, [tabindex]").filter(":visible").not(":disabled").not('[tabindex="-1"]').toArray();
      if (!focusable.length) {
        return;
      }
      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      const active = document.activeElement;
      if (focusable.indexOf(active) === -1) {
        event.preventDefault();
        (event.shiftKey ? last : first).focus();
        return;
      }
      if (event.shiftKey && active === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && active === last) {
        event.preventDefault();
        first.focus();
      }
    }
    /**
         * Build the overlay/dialog DOM once and bind close handlers.
         */    static ensureDom() {
      let $overlay = jQuery("#phpcompat-modal-overlay");
      if ($overlay.length) {
        return $overlay;
      }
      $overlay = jQuery("<div/>", {
        id: "phpcompat-modal-overlay",
        class: "phpcompat-modal-overlay"
      }).hide();
      const $dialog = jQuery("<div/>", {
        class: "phpcompat-modal",
        role: "dialog",
        "aria-modal": "true",
        "aria-labelledby": "phpcompat-modal-title"
      });
      $dialog.append(jQuery("<h2/>", {
        id: "phpcompat-modal-title",
        class: "phpcompat-modal-title"
      }));
      $dialog.append(jQuery("<div/>", {
        class: "phpcompat-modal-message"
      }));
      $dialog.append(jQuery("<div/>", {
        class: "phpcompat-modal-actions"
      }));
      $overlay.append($dialog).appendTo(document.body);
      $overlay.on("click", event => {
        if (event.target === $overlay.get(0) && Modal.dismissible) {
          Modal.hide();
        }
      });
      $overlay.on("click", ".phpcompat-modal-close", () => {
        if (Modal.dismissible) {
          Modal.hide();
        }
      });
      jQuery(document).on("keydown.phpcompatModal", event => {
        if (!$overlay.is(":visible")) {
          return;
        }
        if (event.key === "Escape" && Modal.dismissible) {
          Modal.hide();
          return;
        }
        if (event.key === "Tab" && !Modal.dismissible) {
          Modal.trapTab($overlay, event);
        }
      });
      return $overlay;
    }
  }
  Modal.previousFocus = null;
  Modal.pendingResolve = null;
  Modal.dismissible = true;
  var Modal$1 =  Object.freeze({
    __proto__: null,
    Modal: Modal
  });
  /**
     * StandardScanLoop - drives one target's Standard (in-process) scan.
     *
     * Standard is paced by time on the server: each request scans from an offset
     * until its budget runs out and answers with next_offset. The client carries
     * the offset, so a retried request re-scans rather than skips.
     *
     * Kept out of ScanManager to hold that file under the 800-line cap; the
     * verdict, failure and stop rendering stay in ScanManager and are reached
     * through the instance passed in.
     */
  /** Pause between scan requests, as between exec batches. */  const REQUEST_GAP_MS = 100;
  /**
     * Update the progress bar by files done.
     */  function updateFileProgress($container, done, total) {
    const progressPercent = total > 0 ? Math.round(done / total * 100) : 0;
    $container.find(".phpcompat-progress-fill").css("width", `${progressPercent}%`);
    $container.find(".phpcompat-progress-text").text(`Scanned ${done} of ${total} files...`);
  }
  /**
     * Scan one target in Standard mode.
     *
     * A request that dies (most likely out of memory on one file) is retried
     * once from the same offset: the server recorded the file it was on, and
     * the retry re-scans what was lost and skips that file.
     *
     * @param {object} manager ScanManager instance (ajaxClient, isScanning,
     *                         markStopped, failTarget, showProgressiveResults,
     *                         finalizeScan).
     * @returns {Promise<string>} The scan outcome ScanManager's methods return.
     */  async function runStandardScan(manager, progress, $container, $flag, target) {
    const total = progress.total_files;
    const allResults = [];
    let offset = 0;
    let request = 1;
    let retried = false;
    while (offset < total) {
      if (!manager.isScanning) {
        return manager.markStopped($container, $flag, target, `after ${offset} of ${total} files`);
      }
      updateFileProgress($container, offset, total);
      let data = null;
      try {
        const response = await manager.ajaxClient.processBatch(progress.scan_id, request, offset);
        data = response && response.success ? response.data : null;
        if (!data) {
          throw new Error(response?.data?.message || "Batch failed");
        }
      } catch (error) {
        if (!retried) {
          retried = true;
          continue;
        }
        console.error(`Request ${request} failed:`, error);
        return manager.failTarget($container, $flag, target, "Batch failed", `Batch ${request} failed: ${error.message}`);
      }
      if (data.failed) {
        return manager.failTarget($container, $flag, target, "Scan failed", data.output);
      }
      if (!(Number(data.next_offset) > offset)) {
        return manager.failTarget($container, $flag, target, "Scan failed", "The scan stopped making progress.");
      }
      retried = false;
      allResults.push(data);
      manager.showProgressiveResults($container, data);
      offset = Number(data.next_offset);
      request++;
      if (offset < total) {
        await new Promise(resolve => setTimeout(resolve, REQUEST_GAP_MS));
      }
    }
    return manager.finalizeScan($container, $flag, allResults, progress, target);
  }
  /**
     * ScanManager - Handles the scanning process, batch processing, and scan coordination
     */
  /**
     * Modes the core runs itself. 'local' is the EXEC engine ("Low memory
     * scan") — both run locally; the id predates 'standard' (the in-process
     * engine). Do not rename it: the stored option and add-ons key off it.
     * Any other mode belongs to an add-on and runs through ScanModeRegistry.
     */  const CORE_MODES = [ "local", "standard" ];
  /**
     * How a target's scan ended. Only COMPLETE may be presented as a verdict on
     * the whole target: PARTIAL skipped files, STOPPED was cut short, FAILED
     * analysed nothing usable.
     */  const OUTCOME = Object.freeze({
    COMPLETE: "complete",
    PARTIAL: "partial",
    STOPPED: "stopped",
    FAILED: "failed"
  });
  class ScanManager {
    constructor(ajaxClient, optionsManager, targetsManager, systemChecker, scanModes) {
      this.ajaxClient = ajaxClient;
      this.optionsManager = optionsManager;
      this.targetsManager = targetsManager;
      this.systemChecker = systemChecker;
      this.scanModes = scanModes;
      this.isScanning = false;
      this.currentScanId = null;
      this.runningMode = null;
    }
    /**
         * Fire a document-level event other scripts can listen to. General
         * extension points, for core and add-on modes alike:
         * - phpcompat:scan-start ({mode}) when a Start click begins a scan,
         *   before the first target;
         * - phpcompat:scan-end ({mode}) when that scan is over (finished,
         *   stopped or failed).
         *
         * A listener that throws must not leave the scanner locked (jQuery
         * passes its exception on to us, mid start or mid clean-up), so it is
         * logged and swallowed.
         */    static emit(name, detail) {
      try {
        jQuery(document).trigger(name, [ detail ]);
      } catch (error) {
        console.error(`A ${name} listener failed:`, error);
      }
    }
    /**
         * Initialize scan manager
         */    init() {
      this.bindEvents();
      this.applyModeAvailability();
      this.restoreScanMode();
    }
    /**
         * Whether a mode is one the core runs itself
         */    isCoreMode(mode) {
      return CORE_MODES.includes(mode);
    }
    /**
         * Whether a mode can be selected right now: a core mode the system check
         * said this server can run, or an add-on mode with a registered handler
         * and a card in the Scan Mode popup.
         */    isModeSelectable(mode) {
      if (!mode) {
        return false;
      }
      if (this.isCoreMode(mode)) {
        return !!this.systemChecker && this.systemChecker.isModeAvailable(mode);
      }
      return !!this.scanModes && this.scanModes.has(mode) && jQuery(".phpcompat-mode-card").filter((index, card) => jQuery(card).attr("data-mode") === mode).length > 0;
    }
    /**
         * Mark the core modes this server cannot run, show why, and badge the
         * recommended one. Runs after the system check (App awaits it before
         * ScanManager.init) and again whenever mode switching is unlocked.
         *
         * An unavailable card stays checkable: checking it is how a user reads
         * its reason (and, for Low memory, the system check under Details).
         * ScanModePicker keeps Save disabled for it instead.
         */    applyModeAvailability() {
      const checker = this.systemChecker;
      const recommended = checker ? checker.getRecommendedMode() : "";
      jQuery(".phpcompat-mode-card").each((index, element) => {
        const $card = jQuery(element);
        const mode = String($card.attr("data-mode") || "");
        if (!this.isCoreMode(mode)) {
          return;
        }
        const available = !!checker && checker.isModeAvailable(mode);
        const reason = available || !checker ? "" : checker.getModeReason(mode);
        $card.toggleClass("is-unavailable", !available);
        $card.find(".phpcompat-mode-badge").prop("hidden", mode !== recommended);
        $card.find(".phpcompat-mode-reason").text(reason).prop("hidden", reason === "");
      });
    }
    /**
         * Select the Scan Mode the user last chose, persisted server-side via
         * OptionsManager (loaded before this runs in the App bootstrap), when it
         * can run here; otherwise the mode the system check recommends. A site
         * that lost exec() or its add-on since the last visit thus lands on a
         * mode that works. Passes persist=false: re-applying the loaded value
         * must not trigger a save, and a fallback is not the user's choice — a
         * host that regains exec() gets its recommended mode back.
         */    restoreScanMode() {
      const stored = this.optionsManager.getScanMode();
      const candidate = this.isModeSelectable(stored) ? stored : this.systemChecker ? this.systemChecker.getRecommendedMode() : "";
      if (!candidate) {
        this.updateStartButtonState();
        return;
      }
      this.setScanMode(candidate, false);
    }
    /**
         * Bind event handlers for scan controls
         */    bindEvents() {
      jQuery("#phpcompat-start-scan").on("click", () => {
        this.startScan();
      });
      jQuery("#phpcompat-stop-scan").on("click", () => {
        this.stopScan();
      });
      jQuery("#phpcompat-scan-mode").on("change", () => {
        const modeIgnoresBatchSize = this.getScanMode() !== "local";
        jQuery("#phpcompat-batch-size-row").prop("hidden", modeIgnoresBatchSize);
        jQuery("#batch-size").prop("disabled", modeIgnoresBatchSize);
        this.updateStartButtonState();
      });
    }
    /**
         * Set the scan mode: sync the hidden input and the page's selected-mode
         * readout, and fire the change handlers.
         *
         * Persisting does not depend on the mode changing: a mode a link
         * preselected is shown but unsaved, and Save on it must still store it
         * (OptionsManager skips a value already saved).
         */    setScanMode(mode, persist = true) {
      const $input = jQuery("#phpcompat-scan-mode");
      if ($input.val() !== mode) {
        $input.val(mode).trigger("change");
        this.renderCurrentMode(mode);
      }
      if (persist && this.isRunnableMode(mode)) {
        this.optionsManager.setScanMode(mode);
      }
    }
    /**
         * Show the selected mode on the page: its card's title (label plus any
         * icon) without the Recommended badge, which is advice for choosing,
         * not part of the mode's name.
         */    renderCurrentMode(mode) {
      const $title = jQuery(".phpcompat-mode-card").filter((index, card) => jQuery(card).attr("data-mode") === mode).find(".phpcompat-mode-card-title").first().clone();
      $title.find(".phpcompat-mode-badge").remove();
      const $current = jQuery("#phpcompat-mode-current").attr("data-mode", mode);
      $current.find(".phpcompat-mode-current-label").empty().append($title.contents());
    }
    /**
         * Whether a mode can actually scan: a core mode, or an add-on mode with
         * a registered handler. Availability on this server is separate.
         */    isRunnableMode(mode) {
      return this.isCoreMode(mode) || !!this.scanModes && this.scanModes.has(mode);
    }
    /**
         * Lock/unlock mode switching while a scan runs. The hidden input keeps
         * its value; only the selected-mode button gets disabled.
         */    setModeLocked(locked) {
      jQuery("#phpcompat-mode-current").prop("disabled", locked);
      jQuery("#php-version").prop("disabled", locked);
      if (!locked) {
        this.applyModeAvailability();
      }
    }
    /**
         * Get the currently selected scan mode
         */    getScanMode() {
      return jQuery("#phpcompat-scan-mode").val() || "local";
    }
    /**
         * Enable/disable the Start Scan button based on mode + readiness
         */    updateStartButtonState() {
      const mode = this.getScanMode();
      const ready = this.isCoreMode(mode) ? !!this.systemChecker && this.systemChecker.isModeAvailable(mode) : !!this.scanModes && this.scanModes.has(mode);
      jQuery("#phpcompat-start-scan").prop("disabled", !ready);
    }
    /**
         * Start the scanning process
         */    async startScan() {
      if (this.isScanning) {
        return;
      }
      const $button = jQuery("#phpcompat-start-scan");
      const $stopButton = jQuery("#phpcompat-stop-scan");
      const $status = jQuery("#phpcompat-scan-status");
      const mode = this.getScanMode();
      if (!this.isCoreMode(mode)) {
        const handler = this.scanModes ? this.scanModes.get(mode) : null;
        if (!handler) {
          $status.text("That scan mode is unavailable");
          return;
        }
        if (!this.targetsManager.hasSelectedTargets()) {
          $status.text("Select at least one target");
          return;
        }
        this.isScanning = true;
        this.runningMode = mode;
        this.setModeLocked(true);
        $status.text("Running…");
        $button.prop("disabled", true);
        $stopButton.show().prop("disabled", false);
        ScanManager.emit("phpcompat:scan-start", {
          mode: mode
        });
        try {
          await handler.run({
            targets: this.targetsManager.getSelectedTargets(),
            phpVersion: this.optionsManager.getPhpVersion(),
            targetsManager: this.targetsManager,
            shouldContinue: () => this.isScanning,
            skipVendor: this.optionsManager.getSkipVendor()
          });
        } catch (error) {
          console.error("Scan failed:", error);
          $status.text("Scan failed");
        } finally {
          this.isScanning = false;
          this.runningMode = null;
          ScanManager.emit("phpcompat:scan-end", {
            mode: mode
          });
          this.setModeLocked(false);
          this.updateStartButtonState();
          $stopButton.hide();
        }
        return;
      }
      if (!this.targetsManager.hasSelectedTargets()) {
        $status.text("Select at least one target");
        return;
      }
      this.isScanning = true;
      this.runningMode = mode;
      this.setModeLocked(true);
      $status.text("Running…");
      $button.prop("disabled", true);
      $stopButton.show().prop("disabled", false);
      ScanManager.emit("phpcompat:scan-start", {
        mode: mode
      });
      try {
        const selectedTargets = this.targetsManager.getSelectedTargets();
        await this.processTargets(selectedTargets);
      } catch (error) {
        console.error("Scan failed:", error);
        $status.text("Scan failed");
        Modal.show({
          title: "Scan failed",
          message: "The scan hit an unexpected error. Check the browser console for details and try again.",
          tone: "error"
        });
      } finally {
        this.isScanning = false;
        this.runningMode = null;
        ScanManager.emit("phpcompat:scan-end", {
          mode: mode
        });
        this.setModeLocked(false);
        this.updateStartButtonState();
        $stopButton.hide();
      }
    }
    /**
         * Stop the current scan
         */    async stopScan() {
      if (!this.isScanning) {
        return;
      }
      const $button = jQuery("#phpcompat-start-scan");
      const $stopButton = jQuery("#phpcompat-stop-scan");
      const $status = jQuery("#phpcompat-scan-status");
      if (this.runningMode && !this.isCoreMode(this.runningMode)) {
        this.isScanning = false;
        $stopButton.hide().prop("disabled", false).text("Stop Scan");
        this.updateStartButtonState();
        $status.text("Polling stopped. The scan keeps running on the server.");
        return;
      }
      $stopButton.prop("disabled", true).text("Stopping...");
      try {
        const response = await this.ajaxClient.stopScan();
        if (response && response.success) {
          $button.prop("disabled", false).text("Start Scan");
          $stopButton.prop("disabled", false).text("Stop Scan").hide();
          $status.text(`✅ ${response.data.message || "Scan stopped"}`);
          jQuery(".phpcompat-progress").remove();
          jQuery(".phpcompat-batch-results").remove();
        }
      } catch (error) {
        console.error("Failed to stop scan:", error);
        $stopButton.prop("disabled", false).text("Stop Scan");
        $status.html("❌ Failed to stop scan");
      }
      this.isScanning = false;
    }
    /**
         * Process all selected targets
         */    async processTargets(targets) {
      let anyFailed = false;
      let anyPartial = false;
      for (let i = 0; i < targets.length; i++) {
        if (!this.isScanning) {
          break;
        }
        const target = targets[i];
        try {
          const outcome = await this.processTarget(target);
          anyFailed = anyFailed || outcome === OUTCOME.FAILED;
          anyPartial = anyPartial || outcome === OUTCOME.PARTIAL;
        } catch (error) {
          console.error(`Failed to process target ${target.name}:`, error);
          anyFailed = true;
        }
      }
      if (this.isScanning) {
        const $status = jQuery("#phpcompat-scan-status");
        if (anyFailed) {
          $status.text("Some scans failed");
          Modal.show({
            title: "Scan finished with failures",
            message: "Some targets could not be scanned — check the results below each target for details.",
            tone: "error"
          });
        } else if (anyPartial) {
          $status.text("Done, some files not scanned");
          Modal.show({
            title: "Scan finished with skipped files",
            message: "Some files could not be scanned, so those targets are not marked clean. The skipped files are listed in the results below each target.",
            tone: "error"
          });
        } else {
          $status.text("Done");
          Modal.show({
            title: "Scan complete",
            message: "All selected targets were scanned. Results are shown below each target.",
            tone: "success"
          });
        }
      }
    }
    /**
         * Process a single target
         *
         * @returns {Promise<string>} One of OUTCOME.
         */    async processTarget(target) {
      const $cb = jQuery(target.element);
      const $label = $cb.closest(".phpcompat-target-item");
      const $status = jQuery("#phpcompat-scan-status");
      const containerId = `pcp-result-${target.type}-${target.slug.replace(/[^a-z0-9_-]/gi, "_")}`;
      let $container = jQuery(`#${containerId}`);
      if (!$container.length) {
        $container = jQuery("<div/>", {
          id: containerId,
          class: "phpcompat-output main_output",
          css: {
            marginTop: "8px"
          }
        });
        $cb.closest(".phpcompat-target-item").after($container);
      } else {
        $container.text("");
      }
      let $flag = $label.find(".phpcompat-flag");
      if (!$flag.length) {
        $flag = jQuery("<span/>", {
          class: "phpcompat-flag",
          css: {
            marginLeft: "6px"
          }
        }).appendTo($label);
      }
      $flag.html('<span class="spinner is-active"></span>');
      $status.text(`Scanning ${target.name}...`);
      this.targetsManager.setTargetScanning(target.type, target.slug);
      const batchSize = this.optionsManager.getBatchSize();
      const skipVendor = this.optionsManager.getSkipVendor();
      const progressRes = await this.ajaxClient.getProgress(target.type, target.slug, batchSize, skipVendor, this.runningMode || this.getScanMode(), this.optionsManager.getPhpVersion());
      if (progressRes && progressRes.success && progressRes.data) {
        const progress = progressRes.data;
        if (progress.total_files > 0) {
          $container.html(this.createProgressSection(progress));
          if (progress.mode === "standard") {
            return this.processStandard(progress, $container, $flag, target);
          }
          return this.processBatches(progress, $container, $flag, target);
        }
        $container.html('<div class="phpcompat-progress"><strong>No PHP files found to scan</strong><br>The selected target does not contain any PHP files.</div>');
        this.targetsManager.setTargetComplete(target.type, target.slug, 0, 0);
        return OUTCOME.COMPLETE;
      }
      const message = progressRes?.data?.message || "Scan failed";
      $flag.html('❌ <span class="phpcompat-status-count">Scan failed</span>');
      $container.html('<div class="phpcompat-progress"><strong>Scan failed:</strong> <span></span></div>').find("span").text(message);
      this.targetsManager.setTargetFailed(target.type, target.slug);
      return OUTCOME.FAILED;
    }
    /**
         * Create progress section HTML
         */    createProgressSection(progress) {
      return `<div class="phpcompat-progress">\n            <strong>Scan Progress:</strong>\n            Total files: ${progress.total_files}\n            ${this.estimatedBatchesLine(progress)}\n            <div class="phpcompat-progress-bar"><div class="phpcompat-progress-fill" style="width: 0%"></div></div>\n            <div class="phpcompat-progress-text">Preparing to scan...</div>\n        </div>`;
    }
    /**
         * "Estimated batches: N", or nothing when the mode cannot know (Standard
         * is paced by time).
         */    estimatedBatchesLine(progress) {
      return progress.estimated_batches === null || progress.estimated_batches === undefined ? "" : `Estimated batches: ${progress.estimated_batches}`;
    }
    /**
         * Mark a target failed and show why. The engine's own output, when it
         * sent one, goes in as text, never as HTML.
         */    failTarget($container, $flag, target, label, output) {
      $flag.html(`❌ <span class="phpcompat-status-count">${label}</span>`);
      $container.empty();
      if (output) {
        $container.append(jQuery('<pre class="phpcompat-batch-output"></pre>').text(output));
      } else {
        $container.text(label);
      }
      this.targetsManager.setTargetFailed(target.type, target.slug);
      return OUTCOME.FAILED;
    }
    /**
         * Mark a target whose scan the user stopped. What was scanned so far is
         * not a verdict on the target, so no totals and no "Scan Complete!".
         *
         * @param {string} progressText e.g. "after 12 of 40 files"
         */    markStopped($container, $flag, target, progressText) {
      $flag.html('⏹ <span class="phpcompat-status-count">Stopped</span>');
      $container.empty().append(jQuery('<div class="phpcompat-summary"></div>').append(jQuery("<strong></strong>").text("Scan stopped")).append(document.createTextNode(` ${progressText}. Results so far are incomplete, so this target has no verdict.`)));
      this.targetsManager.setTargetFailed(target.type, target.slug, "Stopped");
      return OUTCOME.STOPPED;
    }
    /**
         * Files the Standard engine could not scan (memory, or a crashed request).
         */    countSkipped(allResults) {
      return allResults.reduce((sum, batch) => sum + (Array.isArray(batch.skipped) ? batch.skipped.length : 0), 0);
    }
    /**
         * Process a target in Standard mode (see StandardScanLoop.js)
         */    processStandard(progress, $container, $flag, target) {
      return runStandardScan(this, progress, $container, $flag, target);
    }
    /**
         * Process all batches for a target
         */    async processBatches(progress, $container, $flag, target) {
      const totalBatches = progress.estimated_batches;
      const scanId = progress.scan_id;
      const allResults = [];
      for (let currentBatch = 1; currentBatch <= totalBatches; currentBatch++) {
        if (!this.isScanning) {
          return this.markStopped($container, $flag, target, `after ${currentBatch - 1} of ${totalBatches} batches`);
        }
        this.updateProgressBar($container, currentBatch, totalBatches);
        try {
          const response = await this.ajaxClient.processBatch(scanId, currentBatch);
          if (response && response.success) {
            const batchData = response.data;
            if (batchData && batchData.failed) {
              return this.failTarget($container, $flag, target, "Scan failed", batchData.output);
            }
            allResults.push(batchData);
            this.showProgressiveResults($container, batchData);
          } else {
            throw new Error(response?.data?.message || "Batch failed");
          }
        } catch (error) {
          console.error(`Batch ${currentBatch} failed:`, error);
          $flag.html('❌ <span class="phpcompat-status-count">Batch failed</span>');
          $container.text(`Batch ${currentBatch} failed: ${error.message}`);
          this.targetsManager.setTargetFailed(target.type, target.slug);
          return OUTCOME.FAILED;
        }
        if (currentBatch < totalBatches) {
          await new Promise(resolve => setTimeout(resolve, REQUEST_GAP_MS));
        }
      }
      return this.finalizeScan($container, $flag, allResults, progress, target);
    }
    /**
         * Update progress bar
         */    updateProgressBar($container, currentBatch, totalBatches) {
      const progressPercent = Math.round((currentBatch - 1) / totalBatches * 100);
      const $progressFill = $container.find(".phpcompat-progress-fill");
      const $progressText = $container.find(".phpcompat-progress-text");
      if ($progressFill.length) {
        $progressFill.css("width", `${progressPercent}%`);
      }
      if ($progressText.length) {
        $progressText.text(`Processing batch ${currentBatch} of ${totalBatches}...`);
      }
    }
    /**
         * Show progressive results during scanning
         */    showProgressiveResults($container, batchData) {
      const batchOutput = `<div class="phpcompat-batch">\n            <strong>Batch ${batchData.batch_number}:</strong>\n            ${batchData.output && batchData.output.length > 0 ? '<pre class="phpcompat-batch-output"></pre>' : "<em>No issues found in this batch</em>"}\n        </div>`;
      let $existingResults = $container.find(".phpcompat-batch-results");
      if ($existingResults.length === 0) {
        $container.append('<div class="phpcompat-batch-results"></div>');
        $existingResults = $container.find(".phpcompat-batch-results");
      }
      $existingResults.append(batchOutput);
      if (batchData.output && batchData.output.length > 0) {
        $existingResults.find(".phpcompat-batch-output").last().text(batchData.output);
      }
    }
    /**
         * Finalize scan and show complete results
         *
         * Skipped files are counted BEFORE the verdict: a target with a file
         * that was never analysed is not shown clean, because that file (often
         * a large bundled one) is the likeliest to hold the problem.
         *
         * @returns {string} OUTCOME.COMPLETE, or OUTCOME.PARTIAL when files were skipped.
         */    finalizeScan($container, $flag, allResults, progress, target) {
      const totalErrors = allResults.reduce((sum, batch) => sum + (parseInt(batch.errors, 10) || 0), 0);
      const totalWarnings = allResults.reduce((sum, batch) => sum + (parseInt(batch.warnings, 10) || 0), 0);
      const totalIssues = totalErrors + totalWarnings;
      const skippedCount = this.countSkipped(allResults);
      const phpVersion = this.optionsManager.getPhpVersion();
      let findings = "";
      if (totalErrors > 0 && totalWarnings > 0) {
        findings = `${totalIssues} issue${totalIssues > 1 ? "s" : ""} (${totalErrors} error${totalErrors > 1 ? "s" : ""}, ${totalWarnings} warning${totalWarnings > 1 ? "s" : ""})`;
      } else if (totalErrors > 0) {
        findings = `${totalErrors} error${totalErrors > 1 ? "s" : ""}`;
      } else if (totalWarnings > 0) {
        findings = `${totalWarnings} warning${totalWarnings > 1 ? "s" : ""}`;
      } else if (skippedCount === 0) {
        findings = "No issues found";
      }
      const notScanned = skippedCount > 0 ? `${skippedCount} file${skippedCount > 1 ? "s" : ""} not scanned` : "";
      const statusText = [ findings, notScanned ].filter(Boolean).join(", ");
      let icon = "✅";
      if (totalErrors > 0) {
        icon = "❌";
      } else if (totalWarnings > 0 || skippedCount > 0) {
        icon = "⚠️";
      }
      $flag.html(`${icon} <span class="phpcompat-status-count">${statusText} - PHP ${phpVersion}</span>`);
      this.showFinalResults($container, allResults, progress, phpVersion, skippedCount);
      this.targetsManager.setTargetComplete(target.type, target.slug, totalErrors, totalWarnings, skippedCount);
      return skippedCount > 0 ? OUTCOME.PARTIAL : OUTCOME.COMPLETE;
    }
    /**
         * Show final organized results
         */    showFinalResults($container, allResults, progress, phpVersion, skippedCount = 0) {
      const heading = skippedCount > 0 ? `Scan finished: ${skippedCount} file${skippedCount > 1 ? "s" : ""} not scanned` : "Scan Complete!";
      const leftColumnHtml = `<div class="phpcompat-output-left">\n            <div class="phpcompat-progress">\n                <strong>Scan Progress:</strong>\n                Total files: ${progress.total_files}\n                ${this.estimatedBatchesLine(progress)}\n                <div class="phpcompat-progress-bar"><div class="phpcompat-progress-fill" style="width: 100%"></div></div>\n                <div class="phpcompat-progress-text">${heading}</div>\n            </div>\n            <div class="phpcompat-summary">\n                <strong>${heading}</strong>\n                Total files scanned: ${progress.total_files - skippedCount}\n                ${skippedCount > 0 ? `Skipped files: ${skippedCount}` : ""}\n                Batches processed: ${allResults.length}\n                Target PHP version: ${phpVersion}\n            </div>\n        </div>`;
      let rightColumnHtml = "";
      if (allResults.length > 0) {
        rightColumnHtml = `<div class="phpcompat-output-right">\n                <div class="phpcompat-batch-results">\n                    <div class="phpcompat-batch-results-toggle">\n                        <span>Batch Results (${allResults.length} batches)</span>\n                        <span class="toggle-icon">▼</span>\n                    </div>\n                    <div class="phpcompat-batch-results-content">`;
        allResults.forEach((batchData, index) => {
          rightColumnHtml += `<div class="phpcompat-batch">\n                    <strong>Batch ${batchData.batch_number}:</strong>\n                    ${batchData.output && batchData.output.length > 0 ? `<pre class="phpcompat-batch-output" data-batch="${index}"></pre>` : "<em>No issues found in this batch</em>"}\n                </div>`;
        });
        rightColumnHtml += "</div></div></div>";
      }
      $container.find(".phpcompat-progress").remove();
      $container.find(".phpcompat-batch-results").remove();
      $container.html(leftColumnHtml + rightColumnHtml);
      allResults.forEach((batchData, index) => {
        if (batchData.output && batchData.output.length > 0) {
          $container.find(`.phpcompat-batch-output[data-batch="${index}"]`).text(batchData.output);
        }
      });
      const $toggleButton = $container.find(".phpcompat-batch-results-toggle");
      $toggleButton.on("click", function(e) {
        e.preventDefault();
        const $batchResults = jQuery(this).closest(".phpcompat-batch-results");
        const $toggleIcon = jQuery(this).find(".toggle-icon");
        $batchResults.toggleClass("collapsed");
        if ($batchResults.hasClass("collapsed")) {
          $toggleIcon.text("▶");
        } else {
          $toggleIcon.text("▼");
        }
      });
      const $progressFillFinal = $container.find(".phpcompat-progress-fill");
      if ($progressFillFinal.length) {
        $progressFillFinal.css("width", "100%");
      }
    }
    /**
         * Check if currently scanning
         */    isCurrentlyScanning() {
      return this.isScanning;
    }
  }
  var ScanManager$1 =  Object.freeze({
    __proto__: null,
    ScanManager: ScanManager
  });
  /**
     * UIManager - Handles UI interactions, enhancements, and general UI management
     */  class UIManager {
    constructor() {
      this.init();
    }
    /**
         * Initialize UI manager
         */    init() {
      this.bindEvents();
      this.initializeUI();
    }
    /**
         * Bind general UI event handlers
         */    bindEvents() {
      jQuery(document).on("click", ".phpcompat-how-to-use h2", function() {
        jQuery(this).closest(".phpcompat-how-to-use").toggleClass("collapsed");
      });
      jQuery(document).on("click", "#phpcompat-pin-overview", function() {
        jQuery(".phpcompat-sticky-controls").toggleClass("pinned");
        jQuery(this).toggleClass("active");
      });
    }
    /**
         * Initialize UI elements
         */    initializeUI() {
      jQuery("#phpcompat-stop-scan").hide();
      this.enhanceFormElements();
      this.enhanceProgressBars();
    }
    /**
         * Enhance form elements with better UX
         */    enhanceFormElements() {
      jQuery(".phpcompat-form-group input, .phpcompat-form-group select").on("focus", function() {
        jQuery(this).closest(".phpcompat-form-group").addClass("focused");
      }).on("blur", function() {
        jQuery(this).closest(".phpcompat-form-group").removeClass("focused");
      });
      jQuery(".phpcompat-target-item").on("mouseenter", function() {
        jQuery(this).addClass("hovered");
      }).on("mouseleave", function() {
        jQuery(this).removeClass("hovered");
      });
    }
    /**
         * Enhance progress bars with animations
         */    enhanceProgressBars() {
      jQuery(".phpcompat-progress-fill").css("transition", "width 0.3s ease");
    }
    /**
         * Show loading state for an element
         */    showLoading($element, message = "Loading...") {
      $element.prop("disabled", true);
      const originalText = $element.text();
      $element.data("original-text", originalText);
      $element.text(message);
      return originalText;
    }
    /**
         * Hide loading state for an element
         */    hideLoading($element) {
      $element.prop("disabled", false);
      const originalText = $element.data("original-text");
      if (originalText) {
        $element.text(originalText);
      }
    }
    /**
         * Show success message
         */    showSuccess(message, duration = 3e3) {
      this.showMessage(message, "success", duration);
    }
    /**
         * Show error message
         */    showError(message, duration = 5e3) {
      this.showMessage(message, "error", duration);
    }
    /**
         * Show warning message
         */    showWarning(message, duration = 4e3) {
      this.showMessage(message, "warning", duration);
    }
    /**
         * Show info message
         */    showInfo(message, duration = 3e3) {
      this.showMessage(message, "info", duration);
    }
    /**
         * Show a message with specified type and duration
         */    showMessage(message, type = "info", duration = 3e3) {
      const $messageContainer = jQuery("#phpcompat-messages");
      if (!$messageContainer.length) {
        jQuery('<div id="phpcompat-messages"></div>').insertAfter("#phpcompat-scan-status");
      }
      const messageHtml = `<div class="phpcompat-message phpcompat-message-${type}">\n            <span class="message-text"></span>\n            <button class="message-close">&times;</button>\n        </div>`;
      const $message = jQuery(messageHtml);
      $message.find(".message-text").text(message);
      $messageContainer.append($message);
      setTimeout(() => {
        $message.fadeOut(300, function() {
          jQuery(this).remove();
        });
      }, duration);
      $message.find(".message-close").on("click", function() {
        $message.fadeOut(300, function() {
          jQuery(this).remove();
        });
      });
    }
    /**
         * Update status display
         */    updateStatus(message, type = "info") {
      const $status = jQuery("#phpcompat-scan-status");
      const icon = this.getStatusIcon(type);
      $status.text(`${icon} ${message}`);
    }
    /**
         * Get status icon based on type
         */    getStatusIcon(type) {
      switch (type) {
       case "success":
        return "✅";

       case "error":
        return "❌";

       case "warning":
        return "⚠️";

       case "info":
       default:
        return "ℹ️";
      }
    }
    /**
         * Toggle element visibility with animation
         */    toggleElement($element, show = true, duration = 300) {
      if (show) {
        $element.slideDown(duration);
      } else {
        $element.slideUp(duration);
      }
    }
    /**
         * Fade in element
         */    fadeInElement($element, duration = 300) {
      $element.fadeIn(duration);
    }
    /**
         * Fade out element
         */    fadeOutElement($element, duration = 300) {
      $element.fadeOut(duration);
    }
    /**
         * Scroll to element smoothly
         */    scrollToElement($element, offset = 0) {
      jQuery("html, body").animate({
        scrollTop: $element.offset().top - offset
      }, 500);
    }
    /**
         * Highlight element temporarily
         */    highlightElement($element, duration = 2e3) {
      $element.addClass("highlighted");
      setTimeout(() => {
        $element.removeClass("highlighted");
      }, duration);
    }
    /**
         * Disable form during processing
         */    disableForm() {
      jQuery(".phpcompat-form-group input, .phpcompat-form-group select, .phpcompat-form-group button").prop("disabled", true);
    }
    /**
         * Enable form after processing
         */    enableForm() {
      jQuery(".phpcompat-form-group input, .phpcompat-form-group select, .phpcompat-form-group button").prop("disabled", false);
    }
    /**
         * Reset form to default state
         */    resetForm() {
      jQuery('.phpcompat-form-group input[type="text"], .phpcompat-form-group input[type="number"]').val("");
      jQuery(".phpcompat-form-group select").prop("selectedIndex", 0);
      jQuery('.phpcompat-form-group input[type="checkbox"]').prop("checked", false);
    }
    /**
         * Clear all scan results
         */    clearScanResults() {
      jQuery(".phpcompat-output").remove();
      jQuery(".phpcompat-progress").remove();
      jQuery(".phpcompat-batch-results").remove();
      jQuery(".phpcompat-flag").remove();
    }
    /**
         * Update progress indicator
         */    updateProgress(percent, text = "") {
      const $progressFill = jQuery(".phpcompat-progress-fill");
      const $progressText = jQuery(".phpcompat-progress-text");
      if ($progressFill.length) {
        $progressFill.css("width", `${percent}%`);
      }
      if ($progressText.length && text) {
        $progressText.text(text);
      }
    }
  }
  var UIManager$1 =  Object.freeze({
    __proto__: null,
    UIManager: UIManager
  });
  /**
     * Info tooltips (markup from EH\PHPCompatibilityChecker\Admin\Tooltip).
     *
     * CSS already shows the bubble on hover and keyboard focus. This adds what
     * CSS cannot do:
     * - tap or click pins it open (touch screens have no hover); a second tap,
     *   a tap elsewhere or Escape closes it;
     * - Escape hides a bubble shown by hover or focus without moving the pointer
     *   or focus (WCAG 1.4.13, dismissible);
     * - edge flipping: below the button when there is no room above, aligned to
     *   one side when centring would leave the viewport.
     *
     * Event delegation on the document, so tooltips added later (by an add-on or
     * a popup) work without registering them.
     */  const MARGIN = 8;
  function tipOf(target) {
    return target && target.closest ? target.closest(".phpcompat-tip") : null;
  }
  function place(tip) {
    const button = tip.querySelector(".phpcompat-tip-button");
    const bubble = tip.querySelector(".phpcompat-tip-bubble");
    if (!button || !bubble) {
      return;
    }
    tip.classList.remove("is-below", "is-start", "is-end");
    const rect = button.getBoundingClientRect();
    const width = bubble.offsetWidth;
    const centre = rect.left + rect.width / 2;
    if (rect.top - bubble.offsetHeight - MARGIN * 2 < 0) {
      tip.classList.add("is-below");
    }
    if (centre - width / 2 < MARGIN) {
      tip.classList.add("is-start");
    } else if (centre + width / 2 > document.documentElement.clientWidth - MARGIN) {
      tip.classList.add("is-end");
    }
  }
  function closeAll(except) {
    document.querySelectorAll(".phpcompat-tip.is-open").forEach(tip => {
      if (tip !== except) {
        tip.classList.remove("is-open");
      }
    });
  }
  const Tooltip = {
    ready: false,
    /**
         * Wire the document-level listeners once.
         */
    init() {
      if (this.ready || typeof document === "undefined") {
        return;
      }
      this.ready = true;
      const show = event => {
        const tip = tipOf(event.target);
        if (tip) {
          tip.classList.remove("is-dismissed");
          place(tip);
        }
      };
      document.addEventListener("mouseover", show);
      document.addEventListener("focusin", show);
      document.addEventListener("mouseout", event => {
        const tip = tipOf(event.target);
        if (tip && !tip.contains(event.relatedTarget)) {
          tip.classList.remove("is-dismissed");
        }
      });
      document.addEventListener("click", event => {
        const button = event.target.closest ? event.target.closest(".phpcompat-tip-button") : null;
        if (!button) {
          if (!tipOf(event.target)) {
            closeAll(null);
          }
          return;
        }
        event.preventDefault();
        const tip = tipOf(button);
        const open = !tip.classList.contains("is-open");
        closeAll(tip);
        tip.classList.remove("is-dismissed");
        tip.classList.toggle("is-open", open);
        if (open) {
          place(tip);
        }
      });
      document.addEventListener("keydown", event => {
        if (event.key !== "Escape") {
          return;
        }
        const shown = document.querySelectorAll(".phpcompat-tip.is-open, .phpcompat-tip:hover, .phpcompat-tip:focus-within");
        if (!shown.length) {
          return;
        }
        event.stopPropagation();
        shown.forEach(tip => {
          tip.classList.remove("is-open");
          tip.classList.add("is-dismissed");
        });
      }, true);
    }
  };
  var Tooltip$1 =  Object.freeze({
    __proto__: null,
    Tooltip: Tooltip
  });
  /**
     * ScanPreselect - Open the Scan tab with targets, scan mode and PHP version
     * picked from its URL, so a "Scan now" link elsewhere lands ready to start.
     *
     *     admin.php?page=php-compatibility-scanner
     *         &phpcompat_targets=plugin:akismet/akismet.php,theme:twentytwentyfive
     *         &phpcompat_mode=standard
     *         &phpcompat_php=8.4
     *
     * All three are optional. Nothing is saved: a link must not change the
     * user's settings, so the mode and PHP version apply to this page only and
     * a reload shows the saved state again (the arguments are removed from the
     * address bar once applied). The scan never starts by itself.
     *
     * - phpcompat_targets: comma-separated type:slug, slug exactly as the
     *   targets list's data-slug (plugin basename dir/file.php, theme
     *   directory). Unknown entries are ignored; when at least one matches, the
     *   selection is replaced by the matches.
     * - phpcompat_mode: applied only when ScanManager.isModeSelectable() says so.
     * - phpcompat_php: applied only when #php-version offers it.
     *
     * Fires `phpcompat:preselect-applied` on document, detail
     * { targets: <number checked>, mode: <applied or ''>, php: <applied or ''> }.
     */  const PARAMS = [ "phpcompat_targets", "phpcompat_mode", "phpcompat_php" ];
  const TYPES = [ "plugin", "theme" ];
  const MAX_TARGETS = 200;
  class ScanPreselect {
    constructor(targetsManager, scanManager, optionsManager) {
      this.targetsManager = targetsManager;
      this.scanManager = scanManager;
      this.optionsManager = optionsManager;
    }
    /**
         * Apply the URL's preselect, if any.
         *
         * @returns {Promise<Object|null>} The event detail, or null when the
         *                                 URL carries none of the arguments.
         */    async apply() {
      if (typeof window === "undefined") {
        return null;
      }
      const params = new URLSearchParams(window.location.search);
      if (!PARAMS.some(name => params.has(name))) {
        return null;
      }
      const targets = this.applyTargets(params.get("phpcompat_targets") || "");
      const php = this.optionsManager.setPhpVersion(params.get("phpcompat_php") || "", false) ? this.optionsManager.getPhpVersion() : "";
      this.stripParams();
      const mode = await this.applyMode(params.get("phpcompat_mode") || "");
      const detail = {
        targets: targets,
        mode: mode,
        php: php
      };
      document.dispatchEvent(new CustomEvent("phpcompat:preselect-applied", {
        detail: detail
      }));
      return detail;
    }
    /**
         * Parse type:slug entries.
         *
         * @param {string} raw Comma-separated list.
         * @returns {Array<{type: string, slug: string}>}
         */    parseTargets(raw) {
      return String(raw).split(",").map(entry => {
        const item = entry.trim();
        const colon = item.indexOf(":");
        return colon > 0 ? {
          type: item.slice(0, colon),
          slug: item.slice(colon + 1)
        } : null;
      }).filter(item => item && TYPES.includes(item.type) && item.slug !== "").slice(0, MAX_TARGETS);
    }
    /**
         * Check the listed targets' boxes. The boxes are matched by comparing
         * their data-* values, never by a selector built from URL text.
         *
         * @param {string} raw phpcompat_targets value.
         * @returns {number} How many boxes were checked.
         */    applyTargets(raw) {
      const wanted = new Set(this.parseTargets(raw).map(item => `${item.type}\n${item.slug}`));
      if (!wanted.size) {
        return 0;
      }
      const boxes = Array.from(document.querySelectorAll(".phpcompat-target"));
      const matches = boxes.filter(box => wanted.has(`${box.getAttribute("data-type")}\n${box.getAttribute("data-slug")}`));
      if (!matches.length) {
        return 0;
      }
      boxes.forEach(box => {
        box.checked = matches.includes(box);
      });
      this.targetsManager.updateOverviewDisplay();
      return matches.length;
    }
    /**
         * Select the mode for this page, unsaved. An add-on mode registers
         * from its own script; when it is not selectable yet and the page is
         * still loading, try once more after every script has run. By then the
         * user may have acted: a scan under way, or a mode they picked
         * meanwhile, wins over the link.
         *
         * @param {string} mode phpcompat_mode value.
         * @returns {Promise<string>} The applied mode, or '' when not applied.
         */    async applyMode(mode) {
      if (!mode) {
        return "";
      }
      if (!this.scanManager.isModeSelectable(mode) && document.readyState !== "complete") {
        const before = this.scanManager.getScanMode();
        await new Promise(resolve => window.addEventListener("load", resolve, {
          once: true
        }));
        if (this.scanManager.isCurrentlyScanning() || this.scanManager.getScanMode() !== before) {
          return "";
        }
      }
      if (!this.scanManager.isModeSelectable(mode)) {
        return "";
      }
      this.scanManager.setScanMode(mode, false);
      return mode;
    }
    /**
         * Remove the preselect arguments from the address bar, keeping the rest
         * (page, tab).
         */    stripParams() {
      if (!window.history || typeof window.history.replaceState !== "function") {
        return;
      }
      const url = new URL(window.location.href);
      PARAMS.forEach(name => url.searchParams.delete(name));
      window.history.replaceState(window.history.state, "", url.toString());
    }
  }
  var ScanPreselect$1 =  Object.freeze({
    __proto__: null,
    ScanPreselect: ScanPreselect
  });
  /**
     * ScanModePicker - The Scan Mode popup.
     *
     * The page shows only the selected mode, as a button with a cog. It opens
     * the shared Modal with one card per mode, each with its description. Save
     * applies the checked card through ScanManager.setScanMode(); Close, Escape
     * and the backdrop discard it.
     *
     * The cards are server-rendered into a hidden home node,
     * #phpcompat-mode-picker-home, so SystemChecker and
     * ScanManager.applyModeAvailability() keep writing into them while the
     * popup is shut. open() moves the node into the modal and every close moves
     * it back. Handlers are delegated from document: a later Modal.show()
     * empty()s the modal body, which strips handlers bound on the nodes.
     *
     * A card can be checked even when its mode cannot run here: that is how a
     * user reads why (Low memory's reason, and the system check under its
     * Details). Save is enabled only for a mode ScanManager.isModeSelectable()
     * accepts.
     */  class ScanModePicker {
    constructor(scanManager) {
      this.scanManager = scanManager;
      this.$home = jQuery();
      this.$picker = jQuery();
    }
    /**
         * Bind the selected-mode button, card selection and the Details toggle.
         */    init() {
      this.$home = jQuery("#phpcompat-mode-picker-home");
      this.$picker = this.$home.children(".phpcompat-mode-picker");
      if (!this.$picker.length) {
        return;
      }
      jQuery("#phpcompat-mode-current").on("click", () => {
        this.open();
      });
      jQuery(document).on("change", ".phpcompat-mode-picker .phpcompat-mode-radio", event => {
        this.select(String(event.currentTarget.value));
      });
      jQuery(document).on("click", ".phpcompat-mode-details-toggle", event => {
        const $toggle = jQuery(event.currentTarget);
        const $details = $toggle.closest(".phpcompat-mode-details").toggleClass("collapsed");
        $toggle.attr("aria-expanded", String(!$details.hasClass("collapsed")));
      });
      jQuery(document).on("click", ".phpcompat-recheck-system", event => {
        this.recheck(jQuery(event.currentTarget));
      });
    }
    /**
         * Rerun the system check from Low memory's Details, replacing the
         * server's hour-long cached probe, then refresh every card's
         * availability and reason, and Save, from the new answer.
         *
         * @param {object} $button
         */    async recheck($button) {
      const checker = this.scanManager.systemChecker;
      if (!checker || $button.prop("disabled")) {
        return;
      }
      const $spinner = $button.siblings(".spinner");
      $button.prop("disabled", true);
      $spinner.addClass("is-active");
      try {
        await checker.runPreflightCheck(true);
      } finally {
        this.scanManager.applyModeAvailability();
        this.scanManager.updateStartButtonState();
        this.select(this.getCheckedMode());
        $spinner.removeClass("is-active");
        $button.prop("disabled", false);
      }
    }
    /**
         * Open the popup with the current mode checked, and apply the checked
         * mode on Save.
         */    async open() {
      if (this.scanManager.isScanning) {
        return;
      }
      const current = this.scanManager.getScanMode();
      this.$picker.find(".phpcompat-mode-radio").each((index, radio) => {
        radio.checked = radio.value === current;
      });
      this.$picker.find(".phpcompat-mode-details").addClass("collapsed");
      this.$picker.find(".phpcompat-mode-details-toggle").attr("aria-expanded", "false");
      const choice = Modal.show({
        title: this.$picker.attr("data-title") || "",
        content: this.$picker,
        size: "wide",
        actions: [ {
          label: this.$picker.attr("data-close-label") || "Close",
          value: "close",
          tone: "secondary"
        }, {
          label: this.$picker.attr("data-save-label") || "Save",
          value: "save"
        } ]
      });
      this.select(current);
      this.$picker.find(".phpcompat-mode-radio:checked").trigger("focus");
      const value = await choice;
      const selected = this.getCheckedMode();
      this.$home.append(this.$picker);
      if (value === "save" && this.scanManager.isModeSelectable(selected)) {
        this.scanManager.setScanMode(selected);
      }
    }
    /**
         * Highlight the checked card and enable Save only for a mode that can
         * run here.
         *
         * @param {string} mode
         */    select(mode) {
      this.$picker.find(".phpcompat-mode-card").each((index, card) => {
        const $card = jQuery(card);
        $card.toggleClass("is-selected", $card.attr("data-mode") === mode);
      });
      jQuery('#phpcompat-modal-overlay .phpcompat-modal-action[data-action-value="save"]').prop("disabled", !this.scanManager.isModeSelectable(mode));
    }
    /**
         * @return {string} The checked card's mode, or '' when none is.
         */    getCheckedMode() {
      return String(this.$picker.find(".phpcompat-mode-radio:checked").val() || "");
    }
  }
  var ScanModePicker$1 =  Object.freeze({
    __proto__: null,
    ScanModePicker: ScanModePicker
  });
})(jQuery);
