document.addEventListener("DOMContentLoaded", function () {
    var forms = document.querySelectorAll("#loginForm, #registerForm, #articleForm");
    forms.forEach(function (form) {
        form.addEventListener("submit", function (e) {
            if (!form.checkValidity()) {
                e.preventDefault();
                e.stopPropagation();
            }
            form.classList.add("was-validated");
        });
    });

    var pass1 = document.getElementById("regPass");
    var pass2 = document.getElementById("regPass2");
    var passErr = document.getElementById("passErr");
    if (pass1 && pass2) {
        pass2.addEventListener("input", function () {
            if (pass1.value !== pass2.value) {
                if (passErr) passErr.style.display = "block";
                pass2.setCustomValidity("Parolele nu coincid");
            } else {
                if (passErr) passErr.style.display = "none";
                pass2.setCustomValidity("");
            }
        });
    }

    if (pass1) {
        pass1.addEventListener("input", function () {
            var score = 0;
            if (this.value.length >= 8) score++;
            if (/[A-Z]/.test(this.value)) score++;
            if (/[0-9]/.test(this.value)) score++;
            if (/[^A-Za-z0-9]/.test(this.value)) score++;
            var bar = document.getElementById("strengthBar");
            if (!bar) {
                var wrap = document.createElement("div");
                wrap.className = "progress mt-1";
                wrap.style.height = "4px";
                wrap.innerHTML = "<div id=\"strengthBar\" class=\"progress-bar\" role=\"progressbar\"></div>";
                this.closest(".mb-3").appendChild(wrap);
                bar = document.getElementById("strengthBar");
            }
            var colors = ["bg-danger", "bg-warning", "bg-info", "bg-success"];
            bar.className = "progress-bar " + (colors[score - 1] || "bg-danger");
            bar.style.width = (score * 25) + "%";
        });
    }

    document.querySelectorAll(".alert").forEach(function (el) {
        if (el.id === "cookie-banner") return;
        setTimeout(function () {
            el.style.transition = "opacity 0.5s";
            el.style.opacity = "0";
            setTimeout(function () { el.remove(); }, 500);
        }, 5000);
    });

    console.log("validation.js loaded");
});

function togglePass(id) {
    var el = document.getElementById(id);
    if (el) el.type = el.type === "password" ? "text" : "password";
}

function acceptCookies() {
    localStorage.setItem("cookiesOk", "1");
    var b = document.getElementById("cookie-banner");
    if (b) b.style.display = "none";
}

if (!localStorage.getItem("cookiesOk")) {
    var b = document.getElementById("cookie-banner");
    if (b) b.style.display = "block";
}
