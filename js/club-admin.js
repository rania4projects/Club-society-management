/* =====================================================================
   club-admin.js — Club Administrator pages (dashboard, club info,
   members, events + attendance, announcements).
   Data comes from php/club-admin/*.php
   ===================================================================== */
(() => {
  const esc = Util.esc;

  let clubs = [];

  /** Loads the clubs assigned to this club administrator. */
  const loadClubs = () =>
    Api.get("club-admin/club.php", { action: "list" })
      .then(({ data }) => {
        clubs = data.clubs || [];
        return clubs;
      });

  const selectedClub = () => {
    if (!clubs.length) return null;

    const saved = Number(localStorage.getItem("selectedClubId"));
    return clubs.find(club => club.id === saved) || clubs[0];
  };

  const getClubId = () => selectedClub()?.id || null;

  const setSelectedClub = id => {
    localStorage.setItem("selectedClubId", String(id));
  };

  const renderClubSelector = () => {
    const select = qs("#clubSelect");
    if (!select) return;

    select.innerHTML = clubs.map(club => `
      <option value="${club.id}" ${selectedClub()?.id === club.id ? "selected" : ""}>
        ${esc(club.name)}${club.status !== "active" ? ` (${esc(club.status)})` : ""}
      </option>
    `).join("");

    select.disabled = clubs.length <= 1;
  };

  /** Runs onChange when another club is chosen in the "Managed Club" list. */
  const onClubChange = onChange => {
    const select = qs("#clubSelect");
    if (!select) return;

    select.addEventListener("change", () => {
      setSelectedClub(select.value);
      onChange();
    });
  };

  /** Shows the "no club" message and hides the page content when needed. */
  const requireClub = () => {
    const club = selectedClub();

    if (!club) {
      const main = qs("main");
      Array.from(main.children).forEach(child => {
        if (!child.classList.contains("page-heading")) child.hidden = true;
      });
      main.insertAdjacentHTML(
        "beforeend",
        '<div class="empty-state">No club is assigned to you yet. Please contact the System Administrator.</div>'
      );
      return null;
    }

    return club;
  };

  /** Common start for every club administrator page. */
  const start = onReady => {
    loadClubs()
      .then(() => {
        renderClubSelector();
        if (!requireClub()) return;
        onReady();
      })
      .catch(error => Util.fail(error));
  };

  // -------------------------------------------------------------------
  // Dashboard
  // -------------------------------------------------------------------
  Pages["club-admin-dashboard"] = () => {
    const labels = ["Approved Members", "Pending Requests", "Events", "Announcements"];

    const draw = () => {
      const clubId = getClubId();
      if (!clubId) return;

      UI.render("#statsRoot", UI.StatGrid, {
        loading: true,
        items: labels.map(label => ({ label, value: 0 }))
      });

      Api.get("club-admin/club.php", { action: "dashboard", clubId })
        .then(({ data }) => {
          Util.text("#clubName", data.club.name);
          Util.html("#clubStatus", Util.badge(data.club.status));

          UI.render("#statsRoot", UI.StatGrid, {
            items: [
              { label: labels[0], value: data.members },
              { label: labels[1], value: data.pending },
              { label: labels[2], value: data.events },
              { label: labels[3], value: data.announcements }
            ]
          });
        })
        .catch(error => Util.fail(error));
    };

    onClubChange(draw);
    start(draw);
  };

  // -------------------------------------------------------------------
  // Club information + logo
  // -------------------------------------------------------------------
  Pages["club-admin-club-info"] = () => {
    const preview = qs("#logoPreview");

    const showPreview = src => {
      preview.src = src || "";
      preview.hidden = !src;
    };

    const fill = () => {
      const club = selectedClub();
      if (!club) return;

      new FormValidator("#clubForm").clear();
      setVal("#clubName", club.name);
      setVal("#description", club.description);
      setVal("#location", club.location);
      qs("#logo").value = "";
      showPreview(club.logo ? Util.file(club.logo) : "");
    };

    onClubChange(fill);

    qs("#logo").addEventListener("change", event => {
      const file = event.target.files[0];
      if (!file) return;

      if (!Util.validImage(file)) {
        event.target.value = "";
        Util.msg("Logo must be a JPG, PNG, GIF or WEBP image under 2 MB.", false, "#clubMessage");
        return;
      }

      const reader = new FileReader();
      reader.onload = () => showPreview(reader.result);
      reader.readAsDataURL(file);
    });

    qs("#clubForm").addEventListener("submit", event => {
      event.preventDefault();

      const validator = new FormValidator("#clubForm");
      if (!validator.validate()) return;

      const club = selectedClub();
      if (!club) return;

      const formData = new FormData();
      formData.append("action", "update");
      formData.append("clubId", club.id);
      formData.append("name", val("#clubName"));
      formData.append("description", val("#description"));
      formData.append("location", val("#location"));

      const file = qs("#logo").files[0];
      if (file) formData.append("logo", file);

      const button = qs("#clubForm [type=submit]");
      Util.busy(button, true);

      Api.upload("club-admin/club.php", formData)
        .then(response => {
          const index = clubs.findIndex(item => item.id === club.id);
          if (index >= 0) clubs[index] = response.data.club;

          Util.msg(response.message, true, "#clubMessage");
          renderClubSelector();
          fill();
        })
        .catch(error => Util.fail(error, "#clubMessage", validator))
        .finally(() => Util.busy(button, false));
    });

    start(fill);
  };

  // -------------------------------------------------------------------
  // Members
  // -------------------------------------------------------------------
  Pages["club-admin-members"] = () => {
    const actionsFor = membership => {
      if (membership.status === "pending") {
        return `
          <button class="btn" data-act="approve" data-id="${membership.id}">Approve</button>
          <button class="btn danger" data-act="reject" data-id="${membership.id}">Reject</button>
        `;
      }
      if (membership.status === "approved") {
        return `<button class="btn danger" data-act="remove" data-id="${membership.id}">Remove</button>`;
      }
      return `<button class="btn secondary" data-act="approve" data-id="${membership.id}">Approve Again</button>`;
    };

    const draw = () => {
      const clubId = getClubId();
      if (!clubId) return;

      Util.loadingRow("#memberList", 5);

      Api.get("club-admin/members.php", { clubId })
        .then(({ data }) => {
          Util.html("#memberList", Util.rows(
            data.members || [],
            5,
            membership => `
              <tr>
                <td>${esc(membership.userName || "Unknown user")}</td>
                <td>${esc(membership.studentId || "-")}</td>
                <td>${Util.badge(membership.status)}</td>
                <td>${esc(membership.joinDate)}</td>
                <td><div class="actions">${actionsFor(membership)}</div></td>
              </tr>
            `,
            "No membership requests yet."
          ));
          Util.refreshSearch();
        })
        .catch(error => Util.fail(error));
    };

    onClubChange(draw);

    delegate("#memberList", "click", "[data-act]", (event, button) => {
      const action = button.dataset.act;

      if (action === "remove" && !confirm("Remove this member?")) return;

      Util.busy(button, true);

      Api.post("club-admin/members.php", { action, id: Util.did(button) })
        .then(response => {
          Util.msg(response.message);
          draw();
        })
        .catch(error => {
          Util.fail(error);
          Util.busy(button, false);
        });
    });

    start(draw);
  };

  // -------------------------------------------------------------------
  // Events, registrations and attendance
  // -------------------------------------------------------------------
  Pages["club-admin-events"] = () => {
    let events = [];
    let currentEventId = null;

    const reset = () => {
      qs("#eventForm").reset();
      new FormValidator("#eventForm").clear();
      setVal("#eventId", "");
      Util.text("#saveEventBtn", "Add Event");
      qs("#cancelEditBtn").hidden = true;
    };

    const drawRegistrations = () => {
      const box = qs("#registrationBox");

      if (!currentEventId) {
        box.hidden = true;
        return;
      }

      Util.loadingRow("#registrationList", 3);
      box.hidden = false;

      Api.get("club-admin/events.php", { action: "registrations", id: currentEventId })
        .then(({ data }) => {
          Util.text("#registrationTitle", `Registrations & Attendance — ${data.event.title}`);

          Util.html("#registrationList", Util.rows(
            data.registrations || [],
            3,
            participation => `
              <tr>
                <td>${esc(participation.userName || "Unknown user")}</td>
                <td>${esc(participation.studentId || "-")}</td>
                <td>
                  <select class="attendance-select" data-id="${participation.id}" aria-label="Attendance">
                    ${["registered", "attended", "absent"].map(status => `
                      <option value="${status}" ${participation.attendanceStatus === status ? "selected" : ""}>${status}</option>
                    `).join("")}
                  </select>
                </td>
              </tr>
            `,
            "No registrations yet."
          ));
        })
        .catch(error => {
          currentEventId = null;
          box.hidden = true;
          Util.fail(error);
        });
    };

    const eventRow = event => `
      <tr>
        <td>${esc(event.title)}</td>
        <td>${esc(event.date)} ${esc(event.time || "")}</td>
        <td>${esc(event.location || "-")}</td>
        <td>${Util.badge(event.status)}</td>
        <td>${event.registrations}${event.capacity ? `/${event.capacity}` : ""}</td>
        <td>
          <div class="actions">
            <button class="btn secondary" data-act="edit" data-id="${event.id}">Edit</button>
            <button class="btn secondary" data-act="registrations" data-id="${event.id}">Registrations</button>
            ${event.status !== "cancelled" ? `<button class="btn danger" data-act="cancel" data-id="${event.id}">Cancel</button>` : ""}
            <button class="btn danger" data-act="delete" data-id="${event.id}">Delete</button>
          </div>
        </td>
      </tr>
    `;

    const draw = () => {
      const clubId = getClubId();
      if (!clubId) return;

      Util.loadingRow("#eventList", 6);

      Api.get("club-admin/events.php", { clubId })
        .then(({ data }) => {
          events = data.events || [];

          if (currentEventId && !events.some(item => item.id === currentEventId)) {
            currentEventId = null;
          }

          Util.html("#eventList", Util.rows(events, 6, eventRow, "No events yet."));
          Util.refreshSearch();
          drawRegistrations();
        })
        .catch(error => Util.fail(error));
    };

    const fillForm = item => {
      new FormValidator("#eventForm").clear();
      setVal("#eventId", item.id);
      setVal("#eventTitle", item.title);
      setVal("#eventDescription", item.description);
      setVal("#eventDate", item.date);
      setVal("#eventTime", item.time);
      setVal("#eventLocation", item.location);
      setVal("#eventCapacity", item.capacity || "");
      setVal("#eventStatus", item.status);

      Util.text("#saveEventBtn", "Update Event");
      qs("#cancelEditBtn").hidden = false;
      window.scrollTo(0, 0);
    };

    onClubChange(() => {
      currentEventId = null;
      reset();
      draw();
    });

    delegate("#eventList", "click", "[data-act]", (event, button) => {
      const action = button.dataset.act;
      const id = Util.did(button);
      const item = events.find(current => current.id === id);

      if (!item) return;

      if (action === "edit") {
        fillForm(item);
      }

      if (action === "registrations") {
        currentEventId = id;
        drawRegistrations();
        qs("#registrationBox")?.scrollIntoView({ behavior: "smooth" });
      }

      if (action === "cancel") {
        if (!confirm("Cancel this event?")) return;

        Api.post("club-admin/events.php", { action: "cancel", id })
          .then(response => {
            Util.msg(response.message);
            draw();
          })
          .catch(error => Util.fail(error));
      }

      if (action === "delete") {
        if (!confirm("Delete this event and its registrations?")) return;

        Api.post("club-admin/events.php", { action: "delete", id })
          .then(response => {
            if (currentEventId === id) currentEventId = null;
            if (Number(qs("#eventId").value) === id) reset();

            Util.msg(response.message);
            draw();
          })
          .catch(error => Util.fail(error));
      }
    });

    delegate("#registrationList", "change", ".attendance-select", (event, select) => {
      Api.post("club-admin/events.php", {
        action: "attendance",
        id: Util.did(select),
        status: select.value
      })
        .then(response => {
          Util.msg(response.message);
          draw();
        })
        .catch(error => {
          Util.fail(error);
          drawRegistrations();
        });
    });

    qs("#eventForm").addEventListener("submit", event => {
      event.preventDefault();

      const validator = new FormValidator("#eventForm");
      if (!validator.validate()) return;

      const clubId = getClubId();
      if (!clubId) return;

      const capacity = val("#eventCapacity");

      if (capacity && (!/^\d+$/.test(capacity) || Number(capacity) < 1)) {
        validator.error("#eventCapacity", "Capacity must be at least 1.");
        return;
      }

      const button = qs("#saveEventBtn");
      Util.busy(button, true);

      Api.post("club-admin/events.php", {
        action: "save",
        id: qs("#eventId").value,
        clubId,
        title: val("#eventTitle"),
        description: val("#eventDescription"),
        date: qs("#eventDate").value,
        time: qs("#eventTime").value,
        location: val("#eventLocation"),
        capacity,
        status: qs("#eventStatus").value
      })
        .then(response => {
          Util.msg(response.message);
          reset();
          draw();
        })
        .catch(error => Util.fail(error, "#msg", validator))
        .finally(() => Util.busy(button, false));
    });

    qs("#cancelEditBtn").addEventListener("click", reset);

    reset();
    start(draw);
  };

  // -------------------------------------------------------------------
  // Announcements (shared manager in main.js)
  // -------------------------------------------------------------------
  Pages["club-admin-announcements"] = () => {
    start(() => {
      const manager = initAnnouncements({
        endpoint: "club-admin/announcements.php",
        params: () => (getClubId() ? { clubId: getClubId() } : null),
        clubOf: getClubId
      });

      onClubChange(() => {
        manager.reset();
        manager.draw();
      });
    });
  };
})();
