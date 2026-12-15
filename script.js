// Theme Management (Light / Dark mode persisted in localStorage)
(function initTheme() {
    const saved = localStorage.getItem("edumanage_theme") || "light";
    document.documentElement.setAttribute("data-theme", saved);
    document.addEventListener("DOMContentLoaded", () => {
        const btn = document.getElementById("themeToggle");
        if (btn) {
            btn.textContent = saved === "dark" ? "☀️ Light Mode" : "🌙 Dark Mode";
            btn.addEventListener("click", () => {
                const current = document.documentElement.getAttribute("data-theme") || "light";
                const next = current === "dark" ? "light" : "dark";
                document.documentElement.setAttribute("data-theme", next);
                localStorage.setItem("edumanage_theme", next);
                btn.textContent = next === "dark" ? "☀️ Light Mode" : "🌙 Dark Mode";
            });
        }
    });
})();

// Show / Hide Password Toggle
function togglePassword(inputId, btn) {
    const input = document.getElementById(inputId);
    if (!input) return;
    if (input.type === "password") {
        input.type = "text";
        btn.textContent = "Hide";
    } else {
        input.type = "password";
        btn.textContent = "Show";
    }
}

// Toast Notification Helper
function showToast(message) {
    let container = document.querySelector(".toast-container");
    if (!container) {
        container = document.createElement("div");
        container.className = "toast-container";
        document.body.appendChild(container);
    }
    const toast = document.createElement("div");
    toast.className = "toast";
    toast.textContent = message;
    container.appendChild(toast);
    setTimeout(() => {
        toast.remove();
    }, 3200);
}

// Password Strength Meter & Match Checker
function attachPasswordStrength(passwordId, barId, textId, confirmId, matchId) {
    const pwInput = document.getElementById(passwordId);
    const bar = document.getElementById(barId);
    const text = document.getElementById(textId);
    const confirmInput = confirmId ? document.getElementById(confirmId) : null;
    const matchHint = matchId ? document.getElementById(matchId) : null;

    if (!pwInput || !bar || !text) return;

    function evaluate() {
        const val = pwInput.value;
        let score = 0;
        if (val.length >= 6) score++;
        if (val.length >= 10) score++;
        if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
        if (/\d/.test(val)) score++;
        if (/[^A-Za-z0-9]/.test(val)) score++;

        const levels = [
            { width: "0%", color: "#cbd5e1", label: "Enter at least 6 characters" },
            { width: "25%", color: "#dc2626", label: "Weak password" },
            { width: "50%", color: "#f59e0b", label: "Fair password" },
            { width: "75%", color: "#3b82f6", label: "Good password" },
            { width: "100%", color: "#16a34a", label: "Strong password" }
        ];
        const idx = val.length === 0 ? 0 : Math.min(4, Math.max(1, score));
        bar.style.width = levels[idx].width;
        bar.style.background = levels[idx].color;
        text.textContent = levels[idx].label;
        text.style.color = val.length === 0 ? "" : levels[idx].color;
        checkMatch();
    }

    function checkMatch() {
        if (!confirmInput || !matchHint) return;
        if (!confirmInput.value) {
            matchHint.textContent = "";
            matchHint.className = "field-hint";
            return;
        }
        if (pwInput.value === confirmInput.value) {
            matchHint.textContent = "Passwords match";
            matchHint.className = "field-hint ok";
        } else {
            matchHint.textContent = "Passwords do not match";
            matchHint.className = "field-hint err";
        }
    }

    pwInput.addEventListener("input", evaluate);
    if (confirmInput) {
        confirmInput.addEventListener("input", checkMatch);
    }
}

// Live Username / Email Availability Check on Signup
function attachAvailabilityCheck(fieldId, hintId, type) {
    const input = document.getElementById(fieldId);
    const hint = document.getElementById(hintId);
    if (!input || !hint) return;

    let timer = null;
    input.addEventListener("input", () => {
        clearTimeout(timer);
        const val = input.value.trim();
        if (val.length === 0) {
            hint.textContent = "";
            hint.className = "field-hint";
            input.classList.remove("is-valid", "is-invalid");
            return;
        }
        if (type === "username") {
            if (!/^[A-Za-z0-9_]{3,30}$/.test(val) || !/[A-Za-z]/.test(val)) {
                hint.textContent = "Use 3–30 chars (letters, numbers, _), including at least 1 letter.";
                hint.className = "field-hint err";
                input.classList.add("is-invalid");
                input.classList.remove("is-valid");
                return;
            }
        } else if (type === "email") {
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(val)) {
                hint.textContent = "Enter a valid email address (e.g. name@example.com).";
                hint.className = "field-hint err";
                input.classList.add("is-invalid");
                input.classList.remove("is-valid");
                return;
            }
        }

        hint.textContent = "Checking availability...";
        hint.className = "field-hint";

        timer = setTimeout(async () => {
            try {
                const res = await fetch(`api.php?action=check_availability&type=${encodeURIComponent(type)}&value=${encodeURIComponent(val)}`);
                if (!res.ok) return;
                const data = await res.json();
                if (data.valid === false) {
                    hint.textContent = data.error || `Invalid ${type}`;
                    hint.className = "field-hint err";
                    input.classList.add("is-invalid");
                    input.classList.remove("is-valid");
                } else if (data.available) {
                    hint.textContent = `${type === "email" ? "Email" : "Username"} is available`;
                    hint.className = "field-hint ok";
                    input.classList.add("is-valid");
                    input.classList.remove("is-invalid");
                    input.dataset.available = "1";
                } else {
                    hint.textContent = `${type === "email" ? "Email" : "Username"} is already registered`;
                    hint.className = "field-hint err";
                    input.classList.add("is-invalid");
                    input.classList.remove("is-valid");
                    input.dataset.available = "0";
                }
            } catch (err) {
                // Fail silently if offline
            }
        }, 350);
    });
}

// Comprehensive Section-by-Section Signup Validation
function initSignupValidation() {
    const form = document.getElementById("signupForm");
    if (!form) return;

    const fullName = document.getElementById("full_name");
    const username = document.getElementById("signupUsername");
    const email = document.getElementById("signupEmail");
    const phone = document.getElementById("phone");
    const role = document.getElementById("role");
    const course = document.getElementById("course");
    const department = document.getElementById("department");
    const password = document.getElementById("signupPassword");
    const confirmPassword = document.getElementById("confirmPassword");

    function setFieldState(el, hintId, ok, msg, neutralWhenEmpty = false) {
        if (!el) return true;
        const hint = document.getElementById(hintId);
        const val = el.value.trim();
        if (neutralWhenEmpty && val === "") {
            el.classList.remove("is-valid", "is-invalid");
            if (hint) {
                hint.textContent = msg || "";
                hint.className = "field-hint";
            }
            return true;
        }
        el.classList.toggle("is-valid", ok);
        el.classList.toggle("is-invalid", !ok);
        if (hint && msg !== null) {
            hint.textContent = msg;
            hint.className = "field-hint " + (ok ? "ok" : "err");
        }
        return ok;
    }

    function validateFullName(showOk = true) {
        if (!fullName) return true;
        const v = fullName.value.trim();
        if (v.length < 3 || v.length > 100) {
            return setFieldState(fullName, "fullNameHint", false, "Full name must be 3–100 characters.");
        }
        if (!/^[A-Za-z][A-Za-z\s.'-]{2,99}$/.test(v)) {
            return setFieldState(fullName, "fullNameHint", false, "Start with a letter; only letters, spaces, dots, hyphens, and apostrophes allowed.");
        }
        return setFieldState(fullName, "fullNameHint", true, showOk ? "Looks good!" : "");
    }

    function validateUsername() {
        if (!username) return true;
        const v = username.value.trim();
        if (!/^[A-Za-z0-9_]{3,30}$/.test(v) || !/[A-Za-z]/.test(v)) {
            return setFieldState(username, "usernameHint", false, "Use 3–30 chars (letters, numbers, _), including at least 1 letter.");
        }
        if (username.dataset.available === "0") {
            return setFieldState(username, "usernameHint", false, "Username is already registered.");
        }
        return setFieldState(username, "usernameHint", true, null);
    }

    function validateEmail() {
        if (!email) return true;
        const v = email.value.trim();
        if (v.length > 100 || !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) {
            return setFieldState(email, "emailHint", false, "Enter a valid email address (e.g. you@example.com).");
        }
        if (email.dataset.available === "0") {
            return setFieldState(email, "emailHint", false, "Email is already registered.");
        }
        return setFieldState(email, "emailHint", true, null);
    }

    function validatePhone() {
        if (!phone) return true;
        const v = phone.value.trim();
        if (v === "") {
            return setFieldState(phone, "phoneHint", true, "Optional — 10 to 15 digits if provided", true);
        }
        const digits = v.replace(/\D/g, "");
        if (!/^\+?[0-9\s\-()]{10,18}$/.test(v) || digits.length < 10 || digits.length > 15) {
            return setFieldState(phone, "phoneHint", false, "Enter a valid phone number with 10–15 digits.");
        }
        return setFieldState(phone, "phoneHint", true, "Valid phone number");
    }

    function validateRole() {
        if (!role) return true;
        const allowed = ["student", "faculty", "user"];
        const ok = allowed.includes(role.value);
        const msgMap = {
            student: "Student account: Course selection is required.",
            faculty: "Teacher / Faculty account: Department selection is required.",
            user: "Portal User account: Course & department are optional."
        };
        return setFieldState(role, "roleHint", ok, ok ? msgMap[role.value] : "Please choose a valid account role.");
    }

    function validateCourse() {
        if (!course) return true;
        const currentRole = role ? role.value : "student";
        if (currentRole === "faculty") {
            course.classList.remove("is-valid", "is-invalid");
            return true;
        }
        const v = course.value.trim();
        if (currentRole === "student" && v === "") {
            return setFieldState(course, "courseHint", false, "Please select your enrolled course.");
        }
        if (v === "") {
            return setFieldState(course, "courseHint", true, "Optional for General User", true);
        }
        return setFieldState(course, "courseHint", true, "Selected course: " + v);
    }

    function validateDepartment() {
        if (!department) return true;
        const currentRole = role ? role.value : "student";
        const v = department.value.trim();
        if (currentRole === "faculty" && v === "") {
            return setFieldState(department, "departmentHint", false, "Please select your department (required for Teachers).");
        }
        if (v === "") {
            return setFieldState(department, "departmentHint", true, "Auto-assigned from your course if left blank", true);
        }
        return setFieldState(department, "departmentHint", true, "Department: " + v);
    }

    function validatePassword() {
        if (!password) return true;
        const v = password.value;
        const hint = document.getElementById("passwordHint");
        const errs = [];
        if (v.length < 6 || v.length > 72) errs.push("6–72 characters");
        if (!/[A-Za-z]/.test(v)) errs.push("at least 1 letter");
        if (!/\d/.test(v)) errs.push("at least 1 number");
        if (v.trim() === "" && v.length > 0) errs.push("cannot be only spaces");

        const ok = errs.length === 0;
        password.classList.toggle("is-valid", ok);
        password.classList.toggle("is-invalid", !ok);
        if (hint) {
            if (v.length === 0) {
                hint.textContent = "Must be 6+ characters with at least 1 letter and 1 number.";
                hint.className = "field-hint";
            } else if (!ok) {
                hint.textContent = "Password needs: " + errs.join(", ") + ".";
                hint.className = "field-hint err";
            } else {
                hint.textContent = "Password meets security requirements.";
                hint.className = "field-hint ok";
            }
        }
        return ok;
    }

    function validateConfirmPassword() {
        if (!confirmPassword || !password) return true;
        const v = confirmPassword.value;
        if (v === "") {
            return setFieldState(confirmPassword, "matchHint", false, "Please re-enter your password.");
        }
        if (v !== password.value) {
            return setFieldState(confirmPassword, "matchHint", false, "Passwords do not match.");
        }
        return setFieldState(confirmPassword, "matchHint", true, "Passwords match");
    }

    function updateSectionBadge(sectionId, badgeId, isComplete, hasError) {
        const sec = document.getElementById(sectionId);
        const badge = document.getElementById(badgeId);
        if (!sec || !badge) return;
        sec.classList.toggle("section-valid", isComplete && !hasError);
        sec.classList.toggle("section-error", hasError);
        badge.classList.toggle("status-ok", isComplete && !hasError);
        badge.classList.toggle("status-err", hasError);
        if (hasError) {
            badge.textContent = "Needs Attention";
        } else if (isComplete) {
            badge.textContent = "Verified";
        } else {
            badge.textContent = "Incomplete";
        }
    }

    function refreshSections(strict = false) {
        const fnReady = fullName && fullName.value.trim() !== "";
        const unReady = username && username.value.trim() !== "";
        const emReady = email && email.value.trim() !== "";
        const sec1Valid = (strict || fnReady ? validateFullName() : true)
            && (strict || unReady ? validateUsername() : true)
            && (strict || emReady ? validateEmail() : true)
            && validatePhone();
        const sec1Complete = fnReady && unReady && emReady && sec1Valid;
        const sec1HasErr = !sec1Valid;
        updateSectionBadge("section-personal", "status-personal", sec1Complete, sec1HasErr);

        const rOk = validateRole();
        const cOk = strict || (course && course.value.trim() !== "") ? validateCourse() : true;
        const dOk = strict || (department && department.value.trim() !== "") ? validateDepartment() : true;
        const sec2Valid = rOk && cOk && dOk;
        const roleVal = role ? role.value : "student";
        const sec2Complete = rOk && (
            roleVal === "faculty" ? (department && department.value.trim() !== "") :
            roleVal === "student" ? (course && course.value.trim() !== "") : true
        ) && sec2Valid;
        updateSectionBadge("section-academic", "status-academic", sec2Complete, !sec2Valid);

        const pwReady = password && password.value !== "";
        const cpReady = confirmPassword && confirmPassword.value !== "";
        const pwOk = strict || pwReady ? validatePassword() : true;
        const cpOk = strict || cpReady ? validateConfirmPassword() : true;
        const sec3Valid = pwOk && cpOk;
        const sec3Complete = pwReady && cpReady && sec3Valid;
        updateSectionBadge("section-security", "status-security", sec3Complete, !sec3Valid);

        return sec1Valid && sec2Valid && sec3Valid;
    }

    if (fullName) {
        fullName.addEventListener("input", () => { validateFullName(); refreshSections(false); });
        fullName.addEventListener("blur", () => { validateFullName(); refreshSections(false); });
    }
    if (username) {
        username.addEventListener("input", () => { delete username.dataset.available; refreshSections(false); });
        username.addEventListener("blur", () => { validateUsername(); refreshSections(false); });
    }
    if (email) {
        email.addEventListener("input", () => { delete email.dataset.available; refreshSections(false); });
        email.addEventListener("blur", () => { validateEmail(); refreshSections(false); });
    }
    if (phone) {
        phone.addEventListener("input", () => { validatePhone(); refreshSections(false); });
        phone.addEventListener("blur", () => { validatePhone(); refreshSections(false); });
    }
    if (role) {
        role.addEventListener("change", () => { validateRole(); validateCourse(); validateDepartment(); refreshSections(false); });
    }
    if (course) {
        course.addEventListener("change", () => { validateCourse(); refreshSections(false); });
    }
    if (department) {
        department.addEventListener("change", () => { validateDepartment(); refreshSections(false); });
    }
    if (password) {
        password.addEventListener("input", () => { validatePassword(); if (confirmPassword && confirmPassword.value) validateConfirmPassword(); refreshSections(false); });
        password.addEventListener("blur", () => { validatePassword(); refreshSections(false); });
    }
    if (confirmPassword) {
        confirmPassword.addEventListener("input", () => { validateConfirmPassword(); refreshSections(false); });
        confirmPassword.addEventListener("blur", () => { validateConfirmPassword(); refreshSections(false); });
    }

    form.addEventListener("submit", (e) => {
        const allOk = refreshSections(true);
        if (!allOk) {
            e.preventDefault();
            const firstErr = form.querySelector(".is-invalid");
            if (firstErr) {
                firstErr.focus();
                firstErr.scrollIntoView({ behavior: "smooth", block: "center" });
            }
            showToast("Please fix the highlighted validation errors before submitting.");
        }
    });

    refreshSections(false);
}

// Existing Student Validation (preserved and enhanced)
function validateStudent() {
    const name = document.getElementById("name").value.trim();
    const email = document.getElementById("email").value.trim();
    if (name.length < 3) {
        alert("Name must contain at least 3 characters.");
        return false;
    }
    if (!email.includes("@") || !email.includes(".")) {
        alert("Enter a valid email.");
        return false;
    }
    return confirm("Save this student?");
}

// Live Student Search & Filter (view_students.php)
function initLiveStudentSearch() {
    const searchInput = document.getElementById("studentSearch");
    const courseFilter = document.getElementById("courseFilter");
    const sortSelect = document.getElementById("studentSort");
    const tbody = document.getElementById("studentsTableBody");
    const countLabel = document.getElementById("studentCountBadge");
    if (!searchInput || !tbody) return;

    let timer = null;
    async function loadStudents() {
        const q = searchInput.value.trim();
        const course = courseFilter ? courseFilter.value : "";
        const sort = sortSelect ? sortSelect.value : "newest";
        try {
            const url = `api.php?action=search_students&q=${encodeURIComponent(q)}&course=${encodeURIComponent(course)}&sort=${encodeURIComponent(sort)}`;
            const res = await fetch(url);
            if (!res.ok) return;
            const data = await res.json();
            if (!data.success) return;

            if (countLabel) {
                countLabel.textContent = `${data.students.length} record(s)`;
            }

            if (data.students.length === 0) {
                tbody.innerHTML = `<tr><td colspan="7" style="text-align:center;color:#64748b;">No matching student records found.</td></tr>`;
                return;
            }

            tbody.innerHTML = data.students.map((s) => `
                <tr>
                    <td><strong>#${escapeHtml(String(s.id))}</strong></td>
                    <td>
                        <strong>${escapeHtml(s.name)}</strong>
                        ${s.roll_no ? `<br><small style="color:#64748b;">${escapeHtml(s.roll_no)}</small>` : ""}
                    </td>
                    <td>${escapeHtml(s.email)}</td>
                    <td><span class="badge badge-info">${escapeHtml(s.course)}</span></td>
                    <td>${Number(s.portal_enabled) === 1 ? '<span class="badge badge-success">Enabled</span>' : '<span class="badge badge-secondary">Not set</span>'}</td>
                    <td>${escapeHtml(s.phone || "-")}</td>
                    <td>
                        <a class="btn btn-sm" href="edit_student.php?id=${Number(s.id)}">Edit</a>
                        <a class="btn btn-sm btn-danger" href="delete_student.php?id=${Number(s.id)}" onclick="return confirm('Delete this student?')">Delete</a>
                    </td>
                </tr>
            `).join("");
        } catch (err) {
            // Keep existing table on transient error
        }
    }

    searchInput.addEventListener("input", () => {
        clearTimeout(timer);
        timer = setTimeout(loadStudents, 220);
    });
    if (courseFilter) courseFilter.addEventListener("change", loadStudents);
    if (sortSelect) sortSelect.addEventListener("change", loadStudents);
}

// Live Course Search (user_dashboard.php & courses.php)
function initCourseFilter() {
    const search = document.getElementById("courseSearchInput");
    const cards = document.querySelectorAll("[data-course-card]");
    if (!search || cards.length === 0) return;

    search.addEventListener("input", () => {
        const q = search.value.trim().toLowerCase();
        cards.forEach((card) => {
            const text = card.textContent.toLowerCase();
            card.style.display = text.includes(q) ? "" : "none";
        });
    });
}

function escapeHtml(str) {
    return str
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

// Animated Counter on Dashboard / Home
document.addEventListener("DOMContentLoaded", () => {
    document.querySelectorAll("[data-count]").forEach((el) => {
        const target = parseInt(el.getAttribute("data-count"), 10) || 0;
        if (target <= 0) {
            el.textContent = "0";
            return;
        }
        let current = 0;
        const step = Math.max(1, Math.ceil(target / 20));
        const interval = setInterval(() => {
            current += step;
            if (current >= target) {
                el.textContent = target;
                clearInterval(interval);
            } else {
                el.textContent = current;
            }
        }, 25);
    });

    initLiveStudentSearch();
    initCourseFilter();
});
