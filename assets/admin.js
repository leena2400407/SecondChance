(() => {
    "use strict";

    const $ = id => document.getElementById(id);
    const { users, listings, csrfToken } = JSON.parse($("adminData").textContent);

    const statuses = {
        available: "Available",
        reserved: "Reserved",
        sold: "Sold",
        hidden: "Hidden"
    };

    const conditions = {
        like_new: "Like New",
        good: "Good",
        fair: "Fair"
    };

    const pages = {
        listings: {
            title: "All Listings",
            description: "Browse marketplace listings.",
            headings: ["Listing", "Seller", "Category", "Price", "Status"],
            records: listings,
            values: item => [
                item.title,
                item.seller,
                item.category,
                `${Number(item.price).toFixed(2)} EGP`,
                statuses[item.status] ?? item.status
            ]
        },
        users: {
            title: "All Users",
            description: "View and manage registered accounts.",
            headings: ["Name", "Email", "Phone", "Role"],
            records: users,
            values: user => [
                `${user.fname} ${user.lname}`,
                user.email,
                user.phone || "Not provided",
                user.role
            ]
        }
    };

    const dialog = $("adminDialog");
    let section = "listings";
    let saving = false;

    function element(tag, text) {
        const node = document.createElement(tag);
        node.textContent = text ?? "";
        return node;
    }

    function button(text, className, type = "button") {
        const control = element("button", text);
        control.className = className;
        control.type = type;
        return control;
    }

    function filteredRecords() {
        const page = pages[section];
        const search = $("searchInput").value.trim().toLowerCase();
        const status = $("statusFilter").value;

        return page.records.filter(record => {
            const matchesSearch = page.values(record).join(" ").toLowerCase().includes(search);
            const matchesStatus = section === "users" || !status || record.status === status;
            return matchesSearch && matchesStatus;
        });
    }

    function renderStats() {
        const totals = [
            ["Total Listings", listings.length],
            ["Available Listings", listings.filter(item => item.status === "available").length],
            ["Total Users", users.length],
            ["Administrators", users.filter(user => user.role === "admin").length]
        ];

        for (const [label, total] of totals) {
            const card = document.createElement("article");
            card.className = "admin-stat";
            card.append(element("p", label), element("strong", total));
            $("adminStats").append(card);
        }
    }

    function openDialog(title, content) {
        $("dialogHeading").textContent = title;
        $("dialogBody").replaceChildren(content);
        dialog.showModal();
    }

    function showListing(item) {
        const details = document.createElement("dl");
        details.className = "admin-details";

        const fields = [
            ["ID", item.id],
            ["Title", item.title],
            ["Seller", item.seller],
            ["Category", item.category],
            ["Price", `${Number(item.price).toFixed(2)} EGP`],
            ["Condition", conditions[item.item_condition] ?? item.item_condition],
            ["Status", statuses[item.status] ?? item.status],
            ["Cash on delivery", Number(item.accepts_cash) === 1 ? "Yes" : "No"],
            ["Description", item.description],
            ["Created", item.created_at]
        ];

        for (const [label, value] of fields) {
            details.append(element("dt", label), element("dd", value));
        }

        openDialog("Listing Details", details);
    }

    function openUserEditor(user = null) {
        const form = document.createElement("form");
        form.className = "admin-user-form";

        function addInput(text, name, type, value, required, maxLength) {
            const label = element("label", text);
            const input = document.createElement("input");

            input.name = name;
            input.type = type;
            input.value = value ?? "";
            input.required = required;
            input.maxLength = maxLength;

            label.append(input);
            form.append(label);
            return input;
        }

        if (user) {
            const metadata = element("p", `User #${user.id} · Created ${user.created_at}`);
            metadata.className = "full-width";
            form.append(metadata);
        }

        addInput("First name", "fname", "text", user?.fname, true, 50);
        addInput("Last name", "lname", "text", user?.lname, true, 50);
        addInput("Email", "email", "email", user?.email, true, 255);
        addInput("Phone", "phone", "tel", user?.phone, false, 16);

        const roleLabel = element("label", "Role");
        const role = document.createElement("select");
        role.name = "role";

        if (user?.role !== "admin") {
            role.add(new Option("User", "user"));
        }
        role.add(new Option("Admin", "admin"));
        role.value = user?.role ?? "user";
        roleLabel.append(role);
        form.append(roleLabel);

        const password = addInput(
            user ? "New password (optional)" : "Password",
            "password", "password", "", !user, 72
        );
        password.minLength = 8;
        password.autocomplete = "new-password";

        const message = element("p", "");
        message.className = "full-width admin-form-error";
        message.setAttribute("role", "alert");
        message.hidden = true;

        const actions = document.createElement("div");
        actions.className = "admin-row-actions full-width";

        const save = button(user ? "Save Changes" : "Add User", "admin-button", "submit");
        const remove = button("Delete User", "admin-button danger");

        actions.append(save);
        if (user?.role === "user") {
            actions.append(remove);
        }

        form.append(message, actions);

        async function submit(action) {
            if (saving) return;

            const body = action === "delete" ? new FormData() : new FormData(form);
            body.set("action", action);
            body.set("id", String(user?.id ?? ""));
            body.set("csrf_token", csrfToken);

            saving = true;
            save.disabled = true;
            remove.disabled = true;
            $("closeDialog").disabled = true;
            message.hidden = true;

            try {
                const response = await fetch("adminlogin.php", {
                    method: "POST",
                    body
                });

                if (!response.headers.get("content-type")?.includes("application/json")) {
                    throw new Error("Could not save. Refresh the dashboard and check your admin session.");
                }

                const result = await response.json();
                if (!response.ok || !result.ok) {
                    throw new Error(result.message || "The change could not be saved.");
                }

                window.history.replaceState(null, "", "#users");
                window.location.reload();
            } catch (error) {
                message.textContent = error.message;
                message.hidden = false;
            } finally {
                saving = false;
                save.disabled = false;
                remove.disabled = false;
                $("closeDialog").disabled = false;
            }
        }

        form.addEventListener("submit", event => {
            event.preventDefault();
            submit(user ? "update" : "create");
        });

        remove.addEventListener("click", () => {
            if (window.confirm("Delete this user account?")) {
                submit("delete");
            }
        });

        openDialog(user ? "User Details" : "Add User", form);
    }

    function renderTable() {
        const page = pages[section];
        const records = filteredRecords();
        const header = document.createElement("tr");

        for (const heading of [...page.headings, "Actions"]) {
            const cell = element("th", heading);
            cell.scope = "col";
            header.append(cell);
        }

        $("tableHead").replaceChildren(header);
        $("tableBody").replaceChildren();
        $("resultCount").textContent = `${records.length} records`;
        $("emptyMessage").hidden = records.length > 0;

        for (const record of records) {
            const row = document.createElement("tr");
            row.append(...page.values(record).map(value => element("td", value)));

            const cell = document.createElement("td");
            const view = button("View", "admin-button secondary");

            if (section === "users") {
                view.addEventListener("click", () => openUserEditor(record));
            } else {
                view.addEventListener("click", () => showListing(record));
            }

            cell.append(view);
            row.append(cell);
            $("tableBody").append(row);
        }
    }

    function showSection(name) {
        section = name;
        $("sectionHeading").textContent = pages[name].title;
        $("sectionDescription").textContent = pages[name].description;
        $("searchInput").value = "";
        $("searchInput").placeholder = `Search ${name}...`;
        $("addUserButton").hidden = name !== "users";
        $("statusControl").hidden = name !== "listings";
        $("statusFilter").value = "";

        for (const control of document.querySelectorAll(".admin-sidebar [data-section]")) {
            if (control.dataset.section === name) {
                control.setAttribute("aria-current", "page");
            } else {
                control.removeAttribute("aria-current");
            }
        }

        renderTable();
    }

    function exportCSV() {
        const page = pages[section];
        const rows = filteredRecords().map(record => page.values(record));
        const notice = $("adminNotice");

        if (rows.length === 0) {
            notice.textContent = "No matching records to export.";
            notice.hidden = false;
            return;
        }

        notice.hidden = true;

        function csvCell(value) {
            let text = String(value ?? "");
            if (/^\s*[=+\-@]/.test(text) || /^[\t\r\n]/.test(text)) {
                text = "'" + text;
            }
            return '"' + text.replaceAll('"', '""') + '"';
        }

        const csv = [page.headings, ...rows]
            .map(row => row.map(csvCell).join(","))
            .join("\r\n");

        const url = URL.createObjectURL(
            new Blob(["\uFEFF", csv], { type: "text/csv;charset=utf-8" })
        );
        const link = document.createElement("a");
        link.href = url;
        link.download = `second-chance-${section}.csv`;
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    for (const [value, label] of Object.entries(statuses)) {
        $("statusFilter").add(new Option(label, value));
    }

    for (const control of document.querySelectorAll(".admin-sidebar [data-section]")) {
        control.addEventListener("click", () => showSection(control.dataset.section));
    }

    $("searchInput").addEventListener("input", renderTable);
    $("statusFilter").addEventListener("change", renderTable);
    $("addUserButton").addEventListener("click", () => openUserEditor());
    $("exportButton").addEventListener("click", exportCSV);
    $("closeDialog").addEventListener("click", () => dialog.close());

    dialog.addEventListener("cancel", event => {
        if (saving) event.preventDefault();
    });

    renderStats();
    showSection(window.location.hash === "#users" ? "users" : "listings");
})();