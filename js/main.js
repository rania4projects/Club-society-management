/* =====================================================================
   main.js — shared JavaScript for every page (vanilla JavaScript, ES6)
   - Api:            fetch() calls to the PHP backend (JSON) with the CSRF token
   - Util:           DOM helpers, escaping, badges, messages, tables, CSV
   - FormValidator:  client-side validation (the server validates again)
   - Auth:           session check, role guard, logout
   - Layout:         shared header + footer (includes/header.php, footer.php)
   - UI:             reusable components (dashboard numbers, lists, feeds)
   - Pages:          page controllers (role files add their own pages)
   ===================================================================== */

/** Shortcuts for document.querySelector / querySelectorAll. */
const qs = (selector, root = document) => root.querySelector(selector);
const qsa = (selector, root = document) => Array.from(root.querySelectorAll(selector));

/** Sets the value of an input / select / textarea (if it exists). */
const setVal = (selector, value) => {
  const el = qs(selector);
  if (el) el.value = value ?? "";
};

/** Reads the trimmed value of an input. */
const val = selector => String(qs(selector)?.value ?? "").trim();

/**
 * Event delegation: runs handler(event, matchedElement) when an element
 * matching childSelector inside parentSelector is clicked / changed.
 * Calling it again for the same parent and event replaces the old handler.
 */
function delegate(parentSelector, type, childSelector, handler) {
  const parent = qs(parentSelector);
  if (!parent) return;

  parent._handlers = parent._handlers || {};
  if (parent._handlers[type]) {
    parent.removeEventListener(type, parent._handlers[type]);
  }

  const listener = event => {
    const target = event.target.closest(childSelector);
    if (target && parent.contains(target)) handler(event, target);
  };

  parent._handlers[type] = listener;
  parent.addEventListener(type, listener);
}

class Api {
  static root() {
    return document.body.dataset.root || "";
  }

  static url(path) {
    return Api.root() + "php/" + path;
  }

  /**
   * Sends a request and resolves with the JSON body { success, message, data }.
   * Rejects with an Error that has .status, .errors (field → message) and .message.
   */
  static async request(method, path, data = {}) {
    let url = Api.url(path);

    const options = {
      method,
      credentials: "same-origin",
      headers: { "X-Requested-With": "XMLHttpRequest" }
    };

    if (method === "GET") {
      const params = new URLSearchParams();
      Object.entries(data).forEach(([key, value]) => {
        if (value !== undefined && value !== null) params.append(key, value);
      });
      const query = params.toString();
      if (query) url += "?" + query;
    } else {
      // CSRF protection: every POST carries the token from php/auth/session.php.
      options.headers["X-CSRF-Token"] = Auth.csrf || "";

      if (data instanceof FormData) {
        options.body = data;
      } else {
        const body = new URLSearchParams();
        Object.entries(data).forEach(([key, value]) => {
          body.append(key, value ?? "");
        });
        options.body = body;
      }
    }

    let response;

    try {
      response = await fetch(url, options);
    } catch {
      const error = new Error("Cannot reach the server. Make sure Apache and MySQL are running.");
      error.status = 0;
      error.errors = {};
      throw error;
    }

    let body = {};
    try {
      body = await response.json();
    } catch {
      body = {};
    }

    if (response.ok && body.success) {
      body.data = body.data || {};
      return body;
    }

    const error = new Error(body.message || `Server error (${response.status}). Please try again.`);
    error.status = response.status;
    error.errors = body.errors || {};

    // Session ended on a protected page → back to login.
    if (response.status === 401 && document.body.dataset.role) {
      location.href = Api.root() + "login.html";
    }

    throw error;
  }

  static get(path, data = {}) {
    return Api.request("GET", path, data);
  }

  static post(path, data = {}) {
    return Api.request("POST", path, data);
  }

  /** POST with FormData (file uploads). */
  static upload(path, formData) {
    return Api.request("POST", path, formData);
  }
}

class Util {
  static esc(value) {
    return String(value ?? "").replace(
      /[&<>"']/g,
      char => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;"
      }[char])
    );
  }

  static badge(status) {
    const value = String(status ?? "").toLowerCase();
    return `<span class="badge ${Util.esc(value)}">${Util.esc(status || "-")}</span>`;
  }

  static today() {
    const now = new Date();
    const pad = number => String(number).padStart(2, "0");
    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
  }

  /** Numeric data-id of a clicked element. */
  static did(element) {
    return Number(element.dataset.id);
  }

  static go(path) {
    location.href = Api.root() + path;
  }

  /** URL of an uploaded file (paths are stored relative to the project root). */
  static file(path) {
    if (!path) return "";
    if (/^(https?:|data:)/.test(path)) return path;
    return Api.root() + path;
  }

  /** Puts HTML inside an element. */
  static html(selector, markup) {
    const el = typeof selector === "string" ? qs(selector) : selector;
    if (el) el.innerHTML = markup;
  }

  static text(selector, value) {
    const el = qs(selector);
    if (el) el.textContent = value;
  }

  static msg(message, ok = true, selector = "#msg") {
    const box = qs(selector);
    if (!box) {
      if (!ok) alert(message);
      return;
    }

    box.classList.toggle("bad", !ok);
    box.hidden = false;
    box.textContent = message;
  }

  /**
   * Shows a server error: field errors under the matching inputs
   * (when a validator is given) and the main message in the notice box.
   */
  static fail(error, selector = "#msg", validator = null) {
    if (validator && error.errors) {
      Object.entries(error.errors).forEach(([field, message]) => {
        if (qs("#" + field)) validator.error("#" + field, message);
      });
    }

    Util.msg(error.message || "Something went wrong.", false, selector);
  }

  static rows(list, columns, render, emptyText) {
    if (!list.length) {
      return `<tr><td colspan="${columns}" class="empty">${Util.esc(emptyText)}</td></tr>`;
    }

    return list.map(render).join("");
  }

  static loadingRow(selector, columns) {
    Util.html(selector, `<tr><td colspan="${columns}" class="empty">Loading…</td></tr>`);
  }

  static loadingBox(selector) {
    Util.html(selector, `<div class="empty-state">Loading…</div>`);
  }

  /** Disables a button while a request runs. */
  static busy(button, isBusy) {
    const el = typeof button === "string" ? qs(button) : button;
    if (el) el.disabled = isBusy;
  }

  /** Logo check before upload (the server checks again). */
  static validImage(file) {
    const allowed = ["image/jpeg", "image/png", "image/gif", "image/webp"];
    return allowed.includes(file.type) && file.size <= 2 * 1024 * 1024;
  }

  /** Shows only the elements (target selector) whose text contains the search text. */
  static filter(input) {
    const query = String(input.value || "").toLowerCase().trim();
    const target = input.dataset.target;

    if (!target) return;

    qsa(target).forEach(element => {
      element.style.display = element.textContent.toLowerCase().includes(query) ? "" : "none";
    });
  }

  static refreshSearch() {
    qsa(".search-input").forEach(input => Util.filter(input));
  }

  static csvDownload(filename, rows) {
    const csv = rows
      .map(row =>
        row.map(value => `"${String(value ?? "").replace(/"/g, '""')}"`).join(",")
      )
      .join("\n");

    const blob = new Blob(["﻿" + csv], { type: "text/csv;charset=utf-8" });
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");

    link.href = url;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    link.remove();

    URL.revokeObjectURL(url);
  }
}

class FormValidator {
  constructor(form) {
    this.form = typeof form === "string" ? qs(form) : form;
  }

  error(input, message) {
    const el = typeof input === "string" ? qs(input) : input;
    const box = el?.closest(".form-group")?.querySelector(".error");
    if (box) box.textContent = message;
  }

  clear() {
    if (!this.form) return;
    qsa(".error", this.form).forEach(box => {
      box.textContent = "";
    });
  }

  validate() {
    this.clear();
    if (!this.form) return false;

    let valid = true;

    qsa("input, textarea, select", this.form).forEach(element => {
      if (element.disabled) return;

      const type = String(element.getAttribute("type") || "").toLowerCase();
      if (type === "file" || type === "checkbox" || type === "hidden") return;

      const value = String(element.value ?? "").trim();

      const fail = message => {
        this.error(element, message);
        valid = false;
      };

      if (element.required && !value) {
        fail("This field is required.");
        return;
      }

      if (!value) return;

      if (type === "email" && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
        fail("Enter a valid email address.");
        return;
      }

      const minlength = Number(element.getAttribute("minlength"));
      if (minlength && value.length < minlength) {
        fail(`Minimum ${minlength} characters.`);
        return;
      }

      const maxlength = Number(element.getAttribute("maxlength"));
      if (maxlength && value.length > maxlength) {
        fail(`Maximum ${maxlength} characters.`);
        return;
      }

      if (type === "tel" && !/^[0-9+\-\s]{7,15}$/.test(value)) {
        fail("Enter a valid phone number.");
        return;
      }

      if (element.hasAttribute("data-digits") && !/^\d{6,12}$/.test(value)) {
        fail("Student ID must be 6–12 digits.");
      }
    });

    return valid;
  }
}

class Auth {
  static user = null;
  static csrf = "";

  static routes = {
    student: "student/dashboard.html",
    club_admin: "club-admin/dashboard.html",
    system_admin: "system-admin/dashboard.html"
  };

  static me() {
    return Auth.user;
  }

  static logout() {
    Api.post("auth/logout.php")
      .catch(() => null)
      .finally(() => {
        Auth.user = null;
        localStorage.removeItem("selectedClubId");
        location.href = Api.root() + "login.html";
      });
  }

  /**
   * Checks the session with php/auth/session.php and stores the CSRF token.
   * - Role pages (data-role on <body>): not logged in → login.html,
   *   other role → that user's dashboard.
   * - index / login / register: already logged in → dashboard.
   * Resolves true when the page may continue.
   */
  static async guard() {
    const role = document.body.dataset.role;
    const page = document.body.dataset.page;

    let user = null;

    try {
      const response = await Api.get("auth/session.php");
      user = response.data.user || null;
      Auth.csrf = response.data.csrfToken || "";
    } catch {
      user = null;
    }

    Auth.user = user;

    if (!role) {
      if (user && ["index", "login", "register"].includes(page)) {
        location.href = Api.root() + Auth.routes[user.role];
        return false;
      }
      return true;
    }

    if (!user) {
      location.href = Api.root() + "login.html";
      return false;
    }

    if (user.role !== role) {
      location.href = Api.root() + (Auth.routes[user.role] || "login.html");
      return false;
    }

    return true;
  }
}

/**
 * Shared layout: loads includes/header.php and includes/footer.php into
 * <header id="siteHeader"> and <footer id="siteFooter"> of every HTML page.
 */
class Layout {
  static async load() {
    const root = Api.root();
    const role = document.body.dataset.role || "public";

    try {
      const response = await fetch(`${root}includes/header.php?role=${encodeURIComponent(role)}`, {
        credentials: "same-origin",
        cache: "no-store"
      });

      if (response.status === 401) {
        location.href = root + "login.html";
        return;
      }

      if (response.status === 403) {
        location.href = root + (response.headers.get("X-Redirect") || "login.html");
        return;
      }

      if (response.ok) {
        Util.html("#siteHeader", await response.text());
        Layout.markActive();
      }
      // Other errors: keep the simple header that is already in the page.
    } catch {
      // Server not reachable: keep the simple header.
    }

    try {
      const response = await fetch(root + "includes/footer.php", { cache: "no-store" });
      if (response.ok) Util.html("#siteFooter", await response.text());
    } catch {
      // Keep the default footer text.
    }
  }

  /** Highlights the link of the current page in the navigation. */
  static markActive() {
    const current = location.pathname.split("/").pop() || "index.html";

    qsa("#siteHeader .main-nav a").forEach(link => {
      if (link.getAttribute("href") === current) {
        link.classList.add("active");
        link.setAttribute("aria-current", "page");
      }
    });
  }
}

/* =====================================================================
   UI components — each one fills an element with HTML from its data.
   UI.render("#statsRoot", UI.StatGrid, { items: [...] })
   ===================================================================== */
const UI = {
  render(selector, component, props = {}) {
    const el = typeof selector === "string" ? qs(selector) : selector;
    if (el) component(el, props);
  },

  /** Dashboard numbers — items: [{ label, value }] */
  StatGrid(el, { items = [], loading = false }) {
    el.innerHTML = `
      <div class="grid grid-4">
        ${items.map(item => `
          <div class="stat">
            <strong>${loading ? "…" : Util.esc(item.value)}</strong>
            <span>${Util.esc(item.label)}</span>
          </div>
        `).join("")}
      </div>
    `;
  },

  /** Next events on the student dashboard. */
  UpcomingEvents(el, { events = [], link = "events.html" }) {
    if (!events.length) {
      el.innerHTML = `<p class="muted">No upcoming events.</p>`;
      return;
    }

    el.innerHTML = `
      <ul class="mini-list">
        ${events.map(event => `
          <li>
            <strong>${Util.esc(event.title)}</strong>
            <span class="muted">
              ${Util.esc(event.clubName)} · ${Util.esc(event.date)}${event.time ? " " + Util.esc(event.time) : ""} · ${Util.esc(event.location || "-")}
            </span>
            ${event.myStatus ? Util.badge(event.myStatus) : ""}
          </li>
        `).join("")}
        <li class="mini-more"><a href="${Util.esc(link)}">View all events →</a></li>
      </ul>
    `;
  },

  /** Latest announcements on the student dashboard. */
  LatestAnnouncements(el, { announcements = [], link = "announcements.html" }) {
    if (!announcements.length) {
      el.innerHTML = `<p class="muted">No announcements yet.</p>`;
      return;
    }

    el.innerHTML = `
      <ul class="mini-list">
        ${announcements.map(item => `
          <li>
            <strong>${Util.esc(item.title)}</strong>
            <span class="muted">${Util.esc(item.clubName)} · ${Util.esc(item.publishDate)}</span>
          </li>
        `).join("")}
        <li class="mini-more"><a href="${Util.esc(link)}">View all announcements →</a></li>
      </ul>
    `;
  },

  /** Recent activities table (system administrator dashboard). */
  ActivityTable(el, { activities = [], loading = false }) {
    const body = loading
      ? `<tr><td colspan="2" class="empty">Loading…</td></tr>`
      : Util.rows(
          activities,
          2,
          activity => `
            <tr>
              <td>${Util.esc(activity.date)}</td>
              <td>${Util.esc(activity.text)}</td>
            </tr>
          `,
          "No recent activities."
        );

    el.innerHTML = `
      <div class="table-wrap">
        <table>
          <thead><tr><th>Date</th><th>Activity</th></tr></thead>
          <tbody>${body}</tbody>
        </table>
      </div>
    `;
  },

  /** Searchable / filterable announcements (student page). */
  AnnouncementsFeed(el, { announcements = [] }) {
    const clubs = [...new Set(announcements.map(item => item.clubName))].sort();

    el.innerHTML = `
      <div class="filter-bar">
        <input class="search-input" id="feedSearch" type="search" placeholder="Search announcements" aria-label="Search announcements">
        <select id="feedClub" aria-label="Filter by club">
          <option value="">All clubs</option>
          ${clubs.map(name => `<option value="${Util.esc(name)}">${Util.esc(name)}</option>`).join("")}
        </select>
        <select id="feedOrder" aria-label="Sort">
          <option value="newest">Newest first</option>
          <option value="oldest">Oldest first</option>
        </select>
      </div>
      <p class="muted" id="feedCount"></p>
      <div id="feedList"></div>
    `;

    const draw = () => {
      const text = qs("#feedSearch", el).value.trim().toLowerCase();
      const club = qs("#feedClub", el).value;
      const order = qs("#feedOrder", el).value;

      const visible = announcements
        .filter(item =>
          (!club || item.clubName === club) &&
          (!text ||
            item.title.toLowerCase().includes(text) ||
            item.content.toLowerCase().includes(text) ||
            item.clubName.toLowerCase().includes(text))
        )
        .sort((a, b) => {
          const diff = a.publishDate.localeCompare(b.publishDate) || a.id - b.id;
          return order === "newest" ? -diff : diff;
        });

      qs("#feedCount", el).textContent = `${visible.length} of ${announcements.length} announcements`;

      qs("#feedList", el).innerHTML = visible.length
        ? `<div class="grid grid-2">${visible.map(item => `
            <article class="card announcement-item">
              <h2>${Util.esc(item.title)}</h2>
              <p class="muted">${Util.esc(item.publishDate)} · ${Util.esc(item.clubName)}</p>
              <p class="pre-line">${Util.esc(item.content)}</p>
            </article>
          `).join("")}</div>`
        : `<div class="empty-state">${
            announcements.length ? "No announcements match your search." : "No announcements are available yet."
          }</div>`;
    };

    qs("#feedSearch", el).addEventListener("input", draw);
    qs("#feedClub", el).addEventListener("change", draw);
    qs("#feedOrder", el).addEventListener("change", draw);

    draw();
  }
};

/* =====================================================================
   Pages
   ===================================================================== */
const Pages = {};

Pages.login = () => {
  qs("#forgot")?.addEventListener("click", event => {
    event.preventDefault();
    Util.msg(
      "Please contact the System Administrator to reset your password.",
      true,
      "#loginMessage"
    );
  });

  qs("#loginForm").addEventListener("submit", event => {
    event.preventDefault();

    const validator = new FormValidator("#loginForm");
    if (!validator.validate()) return;

    const button = qs("#loginForm [type=submit]");
    Util.busy(button, true);

    Api.post("auth/login.php", {
      email: val("#email").toLowerCase(),
      password: qs("#password").value,
      remember: qs("#remember")?.checked ? "1" : "0"
    })
      .then(response => {
        Util.msg("Login successful. Redirecting…", true, "#loginMessage");
        Util.go(response.data.redirect);
      })
      .catch(error => {
        Util.fail(error, "#loginMessage", validator);
        Util.busy(button, false);
      });
  });
};

Pages.register = () => {
  qs("#registerForm").addEventListener("submit", event => {
    event.preventDefault();

    const validator = new FormValidator("#registerForm");
    if (!validator.validate()) return;

    if (qs("#password").value !== qs("#confirmPassword").value) {
      validator.error("#confirmPassword", "Passwords do not match.");
      return;
    }

    const button = qs("#registerForm [type=submit]");
    Util.busy(button, true);

    Api.post("auth/register.php", {
      fullName: val("#fullName"),
      email: val("#registerEmail"),
      studentId: val("#studentId"),
      phone: val("#phone"),
      password: qs("#password").value,
      confirmPassword: qs("#confirmPassword").value
    })
      .then(response => {
        Util.msg("Account created successfully. Redirecting…", true, "#registerMessage");
        setTimeout(() => Util.go(response.data.redirect), 600);
      })
      .catch(error => {
        Util.fail(error, "#registerMessage", validator);
        Util.busy(button, false);
      });
  });
};

Pages["student-profile"] = () => {
  const fill = user => {
    setVal("#fullName", user.name);
    setVal("#email", user.email);
    setVal("#studentId", user.studentId);
    setVal("#phone", user.phone);
  };

  if (Auth.me()) fill(Auth.me());

  Api.get("student/profile.php")
    .then(response => fill(response.data.user))
    .catch(error => Util.fail(error, "#profileMessage"));

  qs("#profileForm").addEventListener("submit", event => {
    event.preventDefault();

    const validator = new FormValidator("#profileForm");
    if (!validator.validate()) return;

    const button = qs("#profileForm [type=submit]");
    Util.busy(button, true);

    Api.post("student/profile.php", {
      fullName: val("#fullName"),
      email: val("#email"),
      studentId: val("#studentId"),
      phone: val("#phone")
    })
      .then(response => {
        Auth.user = response.data.user;
        fill(response.data.user);
        Util.msg(response.message, true, "#profileMessage");
      })
      .catch(error => Util.fail(error, "#profileMessage", validator))
      .finally(() => Util.busy(button, false));
  });

  qs("#passwordForm")?.addEventListener("submit", event => {
    event.preventDefault();

    const validator = new FormValidator("#passwordForm");
    if (!validator.validate()) return;

    if (qs("#newPassword").value !== qs("#confirmNewPassword").value) {
      validator.error("#confirmNewPassword", "Passwords do not match.");
      return;
    }

    const button = qs("#passwordForm [type=submit]");
    Util.busy(button, true);

    Api.post("student/profile.php", {
      action: "password",
      currentPassword: qs("#currentPassword").value,
      newPassword: qs("#newPassword").value,
      confirmNewPassword: qs("#confirmNewPassword").value
    })
      .then(response => {
        qs("#passwordForm").reset();
        Util.msg(response.message, true, "#passwordMessage");
      })
      .catch(error => Util.fail(error, "#passwordMessage", validator))
      .finally(() => Util.busy(button, false));
  });
};

/**
 * Shared announcements manager (club administrator + system administrator).
 * options.endpoint : PHP file, e.g. "club-admin/announcements.php"
 * options.params() : extra GET parameters (e.g. { clubId }); null = nothing to load
 * options.clubOf() : club ID used when publishing
 * options.onLoad(data) : optional callback with the server data
 * Returns { draw, reset } so the page can reload the list (e.g. when the club changes).
 */
function initAnnouncements(options) {
  let items = [];

  const resetAnnouncementForm = () => {
    qs("#annForm")?.reset();
    new FormValidator("#annForm").clear();
    setVal("#aId", "");
    Util.text("#saveBtn", "Publish");

    const resetBtn = qs("#resetBtn");
    if (resetBtn) resetBtn.hidden = true;

    if (qs("#aClub") && options.clubOf()) {
      setVal("#aClub", String(options.clubOf()));
    }
  };

  const draw = () => {
    const params = options.params ? options.params() : {};
    if (params === null) return Promise.resolve();

    Util.loadingRow("#list", 6);

    return Api.get(options.endpoint, params)
      .then(response => {
        items = response.data.announcements || [];

        if (options.onLoad) options.onLoad(response.data);

        Util.html("#list", Util.rows(
          items,
          6,
          announcement => `
            <tr>
              <td>${Util.esc(announcement.title)}</td>
              <td>${Util.esc(announcement.clubName || "General")}</td>
              <td>${Util.esc(announcement.publishDate)}</td>
              <td>${Util.esc(announcement.authorName || "-")}</td>
              <td>${Util.badge(announcement.status)}</td>
              <td>
                <div class="actions">
                  <button class="btn secondary" data-act="edit" data-id="${announcement.id}">Edit</button>
                  <button class="btn danger" data-act="delete" data-id="${announcement.id}">Delete</button>
                </div>
              </td>
            </tr>
          `,
          "No announcements yet."
        ));

        Util.refreshSearch();
      })
      .catch(error => {
        Util.html("#list", `<tr><td colspan="6" class="empty">Could not load announcements.</td></tr>`);
        Util.fail(error);
      });
  };

  delegate("#list", "click", "[data-act]", (event, button) => {
    const id = Util.did(button);
    const action = button.dataset.act;
    const item = items.find(announcement => announcement.id === id);

    if (!item) return;

    if (action === "edit") {
      setVal("#aId", item.id);
      setVal("#aTitle", item.title);
      setVal("#aContent", item.content);
      setVal("#aStatus", item.status || "published");
      if (qs("#aClub")) setVal("#aClub", String(item.clubId || ""));

      Util.text("#saveBtn", "Update");
      qs("#resetBtn").hidden = false;
      window.scrollTo(0, 0);
    }

    if (action === "delete") {
      if (!confirm("Delete this announcement?")) return;

      Api.post(options.endpoint, { action: "delete", id })
        .then(response => {
          Util.msg(response.message);
          if (Number(qs("#aId").value) === id) resetAnnouncementForm();
          draw();
        })
        .catch(error => Util.fail(error));
    }
  });

  const form = qs("#annForm");
  if (form._submitHandler) form.removeEventListener("submit", form._submitHandler);

  form._submitHandler = event => {
    event.preventDefault();

    const validator = new FormValidator("#annForm");
    if (!validator.validate()) return;

    const clubId = qs("#aClub") ? (qs("#aClub").value || null) : options.clubOf();

    if (!clubId) {
      Util.msg("Select a club before publishing the announcement.", false);
      return;
    }

    const button = qs("#saveBtn");
    Util.busy(button, true);

    Api.post(options.endpoint, {
      action: "save",
      id: qs("#aId").value,
      clubId,
      title: val("#aTitle"),
      content: val("#aContent"),
      status: qs("#aStatus")?.value || "published"
    })
      .then(response => {
        Util.msg(response.message);
        resetAnnouncementForm();
        draw();
      })
      .catch(error => Util.fail(error, "#msg", validator))
      .finally(() => Util.busy(button, false));
  };

  form.addEventListener("submit", form._submitHandler);

  const resetBtn = qs("#resetBtn");
  if (resetBtn && !resetBtn._bound) {
    resetBtn.addEventListener("click", resetAnnouncementForm);
    resetBtn._bound = true;
  }

  resetAnnouncementForm();
  draw();

  return { draw, reset: resetAnnouncementForm };
}

/* =====================================================================
   Start: menu, logout, search boxes, layout, session check, page
   ===================================================================== */
document.addEventListener("DOMContentLoaded", async () => {
  // Navigation menu (mobile) – the header is loaded later, so listen on the document.
  document.addEventListener("click", event => {
    const toggle = event.target.closest(".nav-toggle");
    if (toggle) {
      const nav = qs(".main-nav");
      nav.classList.toggle("open");
      toggle.setAttribute("aria-expanded", nav.classList.contains("open"));
    }

    const logout = event.target.closest(".logout-link");
    if (logout) {
      event.preventDefault();
      Auth.logout();
    }
  });

  qsa(".search-input").forEach(input => {
    input.addEventListener("input", () => Util.filter(input));
  });

  Layout.load();

  if (!(await Auth.guard())) return;

  document.body.classList.add("ready");

  const page = document.body.dataset.page;

  if (page && typeof Pages[page] === "function") {
    Pages[page]();
  }
});
