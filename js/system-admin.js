/* =====================================================================
   system-admin.js — System Administrator pages (dashboard, users,
   clubs, events, announcements, reports & settings).
   Data comes from php/system-admin/*.php
   ===================================================================== */
(() => {
  const esc = Util.esc;

  const roleLabel = role =>
    String(role || "")
      .replace("_", " ")
      .replace(/\b\w/g, char => char.toUpperCase());

  // -------------------------------------------------------------------
  // Dashboard
  // -------------------------------------------------------------------
  Pages["system-admin-dashboard"] = () => {
    const labels = ["Total Users", "Total Clubs", "Pending Clubs", "Upcoming Events"];

    UI.render("#statsRoot", UI.StatGrid, {
      loading: true,
      items: labels.map(label => ({ label, value: 0 }))
    });
    UI.render("#activityRoot", UI.ActivityTable, { loading: true });

    Api.get("system-admin/reports.php", { action: "dashboard" })
      .then(({ data }) => {
        UI.render("#statsRoot", UI.StatGrid, {
          items: [
            { label: labels[0], value: data.users },
            { label: labels[1], value: data.clubs },
            { label: labels[2], value: data.pendingClubs },
            { label: labels[3], value: data.events }
          ]
        });

        UI.render("#activityRoot", UI.ActivityTable, { activities: data.activities || [] });
      })
      .catch(error => {
        UI.render("#activityRoot", UI.ActivityTable, { activities: [] });
        Util.fail(error);
      });
  };

  // -------------------------------------------------------------------
  // Users
  // -------------------------------------------------------------------
  Pages["system-admin-users"] = () => {
    let users = [];
    let meId = Auth.me()?.id;

    const resetUserForm = () => {
      qs("#userForm").reset();
      new FormValidator("#userForm").clear();
      setVal("#userId", "");
      qs("#userPassword").required = true;
      qs("#userRole").disabled = false;
      qs("#userStatus").disabled = false;
      Util.text("#saveUserBtn", "Add User");
      qs("#cancelUserEdit").hidden = true;
    };

    const userRow = user => `
      <tr>
        <td>${esc(user.name)}</td>
        <td>${esc(user.email)}</td>
        <td>${esc(roleLabel(user.role))}</td>
        <td>${Util.badge(user.status)}</td>
        <td>${esc(user.studentId || "-")}</td>
        <td>
          <div class="actions">
            <button class="btn secondary" data-act="edit" data-id="${user.id}">Edit</button>
            ${user.id !== meId
              ? `<button class="btn ${user.status === "active" ? "danger" : ""}" data-act="toggle" data-id="${user.id}">
                  ${user.status === "active" ? "Deactivate" : "Activate"}
                </button>`
              : ""}
          </div>
        </td>
      </tr>
    `;

    const renderUserTable = () => {
      Util.loadingRow("#userList", 6);

      return Api.get("system-admin/users.php")
        .then(({ data }) => {
          users = data.users || [];
          meId = data.meId;
          Util.html("#userList", Util.rows(users, 6, userRow, "No users yet."));
          Util.refreshSearch();
        })
        .catch(error => Util.fail(error));
    };

    const fillForm = user => {
      new FormValidator("#userForm").clear();
      setVal("#userId", user.id);
      setVal("#userName", user.name);
      setVal("#userEmail", user.email);
      setVal("#userStudentId", user.studentId);
      setVal("#userPhone", user.phone);
      setVal("#userRole", user.role);
      setVal("#userStatus", user.status);
      setVal("#userPassword", "");
      qs("#userPassword").required = false;

      // The administrator cannot change their own role or status.
      const isMe = user.id === meId;
      qs("#userRole").disabled = isMe;
      qs("#userStatus").disabled = isMe;

      Util.text("#saveUserBtn", "Update User");
      qs("#cancelUserEdit").hidden = false;
      window.scrollTo(0, 0);
    };

    delegate("#userList", "click", "[data-act]", (event, button) => {
      const id = Util.did(button);
      const user = users.find(item => item.id === id);

      if (!user) return;

      if (button.dataset.act === "edit") {
        fillForm(user);
      }

      if (button.dataset.act === "toggle") {
        if (user.status === "active" && !confirm(`Deactivate ${user.name}? They will not be able to log in.`)) {
          return;
        }

        Api.post("system-admin/users.php", { action: "toggle", id })
          .then(response => {
            Util.msg(response.message);
            renderUserTable();
          })
          .catch(error => Util.fail(error));
      }
    });

    qs("#userForm").addEventListener("submit", event => {
      event.preventDefault();

      const validator = new FormValidator("#userForm");
      if (!validator.validate()) return;

      const id = qs("#userId").value;
      const password = qs("#userPassword").value;

      if (!id && !password) {
        validator.error("#userPassword", "Password is required for a new user.");
        return;
      }

      const button = qs("#saveUserBtn");
      Util.busy(button, true);

      Api.post("system-admin/users.php", {
        action: "save",
        id,
        name: val("#userName"),
        email: val("#userEmail"),
        studentId: val("#userStudentId"),
        phone: val("#userPhone"),
        role: qs("#userRole").value,
        status: qs("#userStatus").value,
        password
      })
        .then(response => {
          Util.msg(response.message);
          resetUserForm();
          renderUserTable();
        })
        .catch(error => Util.fail(error, "#msg", validator))
        .finally(() => Util.busy(button, false));
    });

    qs("#cancelUserEdit").addEventListener("click", resetUserForm);

    resetUserForm();
    renderUserTable();
  };

  // -------------------------------------------------------------------
  // Clubs
  // -------------------------------------------------------------------
  Pages["system-admin-clubs"] = () => {
    let clubs = [];
    let managers = [];

    const preview = qs("#clubLogoPreview");
    const showPreview = src => {
      preview.src = src || "";
      preview.hidden = !src;
    };

    const managerOptions = selectedId => `
      <option value="">— none —</option>
      ${managers.map(user => `
        <option value="${user.id}" ${user.id === selectedId ? "selected" : ""}>${esc(user.name)}</option>
      `).join("")}
    `;

    const loadManagers = () =>
      Api.get("system-admin/clubs.php", { action: "managers" })
        .then(({ data }) => {
          managers = data.managers || [];
        });

    const resetClubForm = () => {
      qs("#clubForm").reset();
      new FormValidator("#clubForm").clear();
      setVal("#clubId", "");
      showPreview("");
      Util.html("#clubManager", managerOptions(null));
      Util.text("#saveClubBtn", "Create Club");
      qs("#cancelClubEdit").hidden = true;
    };

    const clubRow = club => `
      <tr>
        <td>
          <div class="club-cell">
            ${club.logo ? `<img class="club-thumb" src="${esc(Util.file(club.logo))}" alt="">` : ""}
            <span>${esc(club.name)}<small class="muted"> · ${club.memberCount} members</small></span>
          </div>
        </td>
        <td>${esc(club.managerName || "Unassigned")}</td>
        <td>${Util.badge(club.status)}</td>
        <td>${esc(club.location || "-")}</td>
        <td>
          <div class="actions">
            <button class="btn secondary" data-act="edit" data-id="${club.id}">Edit</button>
            ${club.status === "pending"
              ? `<button class="btn" data-act="approve" data-id="${club.id}">Approve</button>`
              : `<button class="btn secondary" data-act="toggle" data-id="${club.id}">
                  ${club.status === "active" ? "Deactivate" : "Activate"}
                </button>`}
            <button class="btn danger" data-act="delete" data-id="${club.id}">Delete</button>
          </div>
        </td>
      </tr>
    `;

    const renderClubTable = () => {
      Util.loadingRow("#clubList", 5);

      return Api.get("system-admin/clubs.php", { action: "list" })
        .then(({ data }) => {
          clubs = data.clubs || [];
          Util.html("#clubList", Util.rows(clubs, 5, clubRow, "No clubs yet."));
          Util.refreshSearch();
        })
        .catch(error => Util.fail(error));
    };

    const fillForm = club => {
      new FormValidator("#clubForm").clear();
      setVal("#clubId", club.id);
      setVal("#clubName", club.name);
      setVal("#clubDescription", club.description);
      setVal("#clubLocation", club.location);

      // Keep the current administrator visible even if not in the active list.
      let options = managerOptions(club.managerId);
      if (club.managerId && !managers.some(user => user.id === club.managerId)) {
        options += `<option value="${club.managerId}" selected>${esc(club.managerName || "Current administrator")}</option>`;
      }
      Util.html("#clubManager", options);

      setVal("#clubStatus", club.status);
      qs("#clubLogo").value = "";
      showPreview(club.logo ? Util.file(club.logo) : "");

      Util.text("#saveClubBtn", "Update Club");
      qs("#cancelClubEdit").hidden = false;
      window.scrollTo(0, 0);
    };

    delegate("#clubList", "click", "[data-act]", (event, button) => {
      const id = Util.did(button);
      const action = button.dataset.act;
      const club = clubs.find(item => item.id === id);

      if (!club) return;

      if (action === "edit") {
        fillForm(club);
        return;
      }

      if (action === "delete" && !confirm("Delete this club and its memberships, events and announcements?")) {
        return;
      }

      Api.post("system-admin/clubs.php", { action, id })
        .then(response => {
          Util.msg(response.message);
          if (action === "delete" && Number(qs("#clubId").value) === id) resetClubForm();
          renderClubTable();
        })
        .catch(error => Util.fail(error));
    });

    qs("#clubLogo").addEventListener("change", event => {
      const file = event.target.files[0];
      if (!file) return;

      const validator = new FormValidator("#clubForm");

      if (!Util.validImage(file)) {
        event.target.value = "";
        validator.error("#clubLogo", "Use a JPG, PNG, GIF or WEBP image under 2 MB.");
        return;
      }

      validator.error("#clubLogo", "");
      const reader = new FileReader();
      reader.onload = () => showPreview(reader.result);
      reader.readAsDataURL(file);
    });

    qs("#clubForm").addEventListener("submit", event => {
      event.preventDefault();

      const validator = new FormValidator("#clubForm");
      if (!validator.validate()) return;

      const formData = new FormData();
      formData.append("action", "save");
      formData.append("id", qs("#clubId").value);
      formData.append("name", val("#clubName"));
      formData.append("description", val("#clubDescription"));
      formData.append("location", val("#clubLocation"));
      formData.append("managerId", qs("#clubManager").value || "");
      formData.append("status", qs("#clubStatus").value);

      const logo = qs("#clubLogo").files[0];
      if (logo) formData.append("logo", logo);

      const button = qs("#saveClubBtn");
      Util.busy(button, true);

      Api.upload("system-admin/clubs.php", formData)
        .then(response => {
          Util.msg(response.message);
          resetClubForm();
          renderClubTable();
        })
        .catch(error => Util.fail(error, "#msg", validator))
        .finally(() => Util.busy(button, false));
    });

    qs("#cancelClubEdit").addEventListener("click", resetClubForm);

    loadManagers()
      .catch(error => Util.fail(error))
      .finally(() => {
        resetClubForm();
        renderClubTable();
      });
  };

  // -------------------------------------------------------------------
  // Event monitoring
  // -------------------------------------------------------------------
  Pages["system-admin-events"] = () => {
    Util.loadingRow("#eventList", 6);

    Api.get("system-admin/events.php")
      .then(({ data }) => {
        Util.html("#eventList", Util.rows(
          data.events || [],
          6,
          event => `
            <tr>
              <td>${esc(event.title)}</td>
              <td>${esc(event.clubName || "-")}</td>
              <td>${esc(event.date)}${event.time ? ` ${esc(event.time)}` : ""}</td>
              <td>${esc(event.location || "-")}</td>
              <td>${Util.badge(event.status)}</td>
              <td>${event.registrations}${event.capacity ? `/${event.capacity}` : ""} (${event.attended} attended)</td>
            </tr>
          `,
          "No events are available yet."
        ));
        Util.refreshSearch();
      })
      .catch(() => {
        Util.html("#eventList", `<tr><td colspan="6" class="empty">Could not load events.</td></tr>`);
      });
  };

  // -------------------------------------------------------------------
  // Announcements (shared manager in main.js)
  // -------------------------------------------------------------------
  Pages["system-admin-announcements"] = () => {
    let clubsLoaded = false;

    initAnnouncements({
      endpoint: "system-admin/announcements.php",
      params: () => ({ action: "list" }),
      clubOf: () => qs("#aClub").value || null,
      onLoad: data => {
        if (clubsLoaded) return;
        clubsLoaded = true;

        Util.html("#aClub",
          '<option value="">Select club</option>' +
          (data.clubs || []).map(club => `<option value="${club.id}">${esc(club.name)}</option>`).join("")
        );
      }
    });
  };

  // -------------------------------------------------------------------
  // Reports & settings
  // -------------------------------------------------------------------
  Pages["system-admin-reports-settings"] = () => {
    Api.get("system-admin/reports.php", { action: "settings" })
      .then(({ data }) => {
        qs("#eventRegistration").checked = data.eventRegistration;
      })
      .catch(error => Util.fail(error, "#settingsMessage"));

    qs("#saveSettings").addEventListener("click", () => {
      Api.post("system-admin/reports.php", {
        action: "settings",
        eventRegistration: qs("#eventRegistration").checked ? "1" : "0"
      })
        .then(response => Util.msg(response.message, true, "#settingsMessage"))
        .catch(error => Util.fail(error, "#settingsMessage"));
    });

    let reportRows = [];

    qs("#downloadReport").addEventListener("click", () => {
      if (reportRows.length) {
        Util.csvDownload(`club-society-system-report-${Util.today()}.csv`, reportRows);
      }
    });

    qs("#generateReport").addEventListener("click", () => {
      const button = qs("#generateReport");
      Util.busy(button, true);

      Api.get("system-admin/reports.php", { action: "report" })
        .then(response => {
          reportRows = [["Metric", "Value"], ...response.data.rows];

          Util.html("#reportList", response.data.rows.map(row => `
            <tr>
              <td>${esc(row[0])}</td>
              <td>${esc(row[1])}</td>
            </tr>
          `).join(""));

          qs("#reportBox").hidden = false;
          Util.msg(response.message, true, "#reportMessage");
        })
        .catch(error => Util.fail(error, "#reportMessage"))
        .finally(() => Util.busy(button, false));
    });
  };
})();
