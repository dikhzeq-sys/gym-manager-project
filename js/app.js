// ملف جافاسكريبت بسيط لموقع Gym Manager

// دالة لإظهار رسالة في عنصر داخل الصفحة
function showText(el, msg) {
  if (el) {
    el.textContent = msg;
  } else {
    alert(msg);
  }
}

// 1. النماذج التجريبية (الدخول، التسجيل، الملف الشخصي، تعديل النادي)
let demoForms = document.querySelectorAll(".demo-form");
for (let i = 0; i < demoForms.length; i++) {
  demoForms[i].addEventListener("submit", function (e) {
    e.preventDefault();
    alert("تم حفظ وإرسال البيانات بنجاح (عرض تجريبي بدون قاعدة بيانات).");
  });
}

// 2. عرض تفاصيل النادي حسب الرقم في الرابط (club-details.html?id=1)
let clubNameEl = document.getElementById("clubName");
if (clubNameEl && typeof clubs !== "undefined") {
  let params = new URLSearchParams(window.location.search);
  let id = Number(params.get("id"));
  if (id > 0) {
    for (let i = 0; i < clubs.length; i++) {
      if (clubs[i].id === id) {
        clubNameEl.textContent = clubs[i].name;
        document.getElementById("clubImage").src = clubs[i].img;
        document.getElementById("clubImage").alt = clubs[i].name;
        document.getElementById("clubMeta").textContent = clubs[i].rating + " · " + clubs[i].address;
        document.getElementById("clubDesc").textContent = clubs[i].desc;
        break;
      }
    }
  }
}

// 3. البحث وفلترة النوادي
let clubSearch = document.getElementById("clubSearch");
let cityFilter = document.getElementById("cityFilter");
let clubCount = document.getElementById("clubCount");

function filterClubs() {
  let search = clubSearch ? clubSearch.value.trim().toLowerCase() : "";
  let city = cityFilter ? cityFilter.value.trim().toLowerCase() : "";
  let cards = document.querySelectorAll("#clubList .card");
  let count = 0;

  for (let i = 0; i < cards.length; i++) {
    let text = cards[i].textContent.toLowerCase();
    let okSearch = text.indexOf(search) !== -1;
    let okCity = (city === "") || (text.indexOf(city) !== -1);

    if (okSearch && okCity) {
      cards[i].style.display = "";
      count++;
    } else {
      cards[i].style.display = "none";
    }
  }

  if (clubCount) {
    if (count === 0) {
      clubCount.textContent = "لا توجد نوادٍ مطابقة";
    } else if (count === 1) {
      clubCount.textContent = "عرض نادٍ واحد";
    } else if (count === 2) {
      clubCount.textContent = "عرض ناديين";
    } else {
      clubCount.textContent = "عرض " + count + " نوادٍ";
    }
  }
}

if (clubSearch) {
  clubSearch.addEventListener("input", filterClubs);
}
if (cityFilter) {
  cityFilter.addEventListener("change", filterClubs);
}

// 4. البحث في جدول المستخدمين
let userSearch = document.getElementById("userSearch");
if (userSearch) {
  userSearch.addEventListener("input", function () {
    let text = userSearch.value.trim().toLowerCase();
    let rows = document.querySelectorAll(".table tbody tr");

    for (let i = 0; i < rows.length; i++) {
      let rowText = rows[i].textContent.toLowerCase();
      if (rowText.indexOf(text) !== -1) {
        rows[i].style.display = "";
      } else {
        rows[i].style.display = "none";
      }
    }
  });
}

// 5. أزرار الجداول (إلغاء، قبول، رفض، حذف)
document.addEventListener("click", function (e) {
  let btn = e.target.closest("button");
  if (!btn) return;

  let row = btn.closest("tr");
  if (!row) return;

  if (btn.classList.contains("cancel-btn")) {
    if (confirm("هل تريد إلغاء هذا الحجز؟")) {
      let st = row.querySelector(".status");
      if (st) {
        st.textContent = "ملغي";
        st.className = "status red";
      }
      btn.remove();
    }
  }

  if (btn.classList.contains("approve-btn")) {
    let st = row.querySelector(".status");
    if (st) {
      st.textContent = "معتمد";
      st.className = "status";
    }
    btn.parentElement.textContent = "تمت المراجعة";
  }

  if (btn.classList.contains("reject-btn")) {
    let st = row.querySelector(".status");
    if (st) {
      st.textContent = "مرفوض";
      st.className = "status red";
    }
    btn.parentElement.textContent = "تمت المراجعة";
  }

  if (btn.classList.contains("delete-btn")) {
    if (confirm("هل تريد حذف هذا الصف من العرض التجريبي؟")) {
      row.remove();
    }
  }
});

// 6. حاسبة السعرات ومؤشر كتلة الجسم
let calorieForm = document.getElementById("calorieForm");
if (calorieForm) {
  calorieForm.addEventListener("submit", function (e) {
    e.preventDefault();

    let gender = document.getElementById("gender").value;
    let age = Number(document.getElementById("age").value);
    let weight = Number(document.getElementById("weight").value);
    let height = Number(document.getElementById("height").value);
    let activity = Number(document.getElementById("activity").value);

    if (age <= 0 || weight <= 0 || height <= 0) {
      alert("تأكد من إدخال عمر ووزن وطول صحيحين.");
      return;
    }

    // معادلة Mifflin-St Jeor
    let bmr = (10 * weight) + (6.25 * height) - (5 * age);
    if (gender === "male") {
      bmr = bmr + 5;
    } else {
      bmr = bmr - 161;
    }

    let daily = Math.round(bmr * activity);

    // حساب مؤشر كتلة الجسم
    let heightMeter = height / 100;
    let bmi = weight / (heightMeter * heightMeter);

    let statusText = "وزن طبيعي";
    if (bmi < 18.5) {
      statusText = "أقل من الطبيعي";
    } else if (bmi >= 25 && bmi < 30) {
      statusText = "زيادة في الوزن";
    } else if (bmi >= 30) {
      statusText = "سمنة";
    }

    document.getElementById("dailyCalories").textContent = daily + " سعرة";
    document.getElementById("bmiValue").textContent = bmi.toFixed(1);
    document.getElementById("bmiStatus").textContent = statusText;
    document.getElementById("calorieAdvice").textContent =
      "هذا تقدير للمحافظة على الوزن تقريباً، واحتياجك الفعلي قد يختلف.";
  });
}

// 7. البحث عن سعرات المنتج بالباركود (Open Food Facts)
let barcodeForm = document.getElementById("barcodeForm");
if (barcodeForm) {
  barcodeForm.addEventListener("submit", function (e) {
    e.preventDefault();

    let code = document.getElementById("barcodeInput").value.trim();
    let result = document.getElementById("barcodeResult");

    if (code === "") {
      showText(result, "اكتب رقم الباركود أولاً.");
      return;
    }

    showText(result, "جاري البحث عن المنتج...");

    fetch("https://world.openfoodfacts.org/api/v2/product/" + encodeURIComponent(code) + ".json")
      .then(function (res) {
        return res.json();
      })
      .then(function (data) {
        if (data.status !== 1 || !data.product) {
          showText(result, "لم نعثر على المنتج. تأكد من رقم الباركود أو جرّب منتجاً آخر.");
          return;
        }

        let name = data.product.product_name || "منتج بدون اسم";
        let kcal = "غير متوفرة";
        if (data.product.nutriments && data.product.nutriments["energy-kcal_100g"] !== undefined) {
          kcal = data.product.nutriments["energy-kcal_100g"];
        }

        showText(result, "اسم المنتج: " + name + " | السعرات لكل 100 غرام: " + kcal);
      })
      .catch(function () {
        showText(result, "تعذر الاتصال بقاعدة البيانات. تحقق من الإنترنت وحاول مرة أخرى.");
      });
  });
}

// 8. تحديد الموقع الحالي
let locateBtn = document.getElementById("locateBtn");
if (locateBtn) {
  locateBtn.addEventListener("click", function () {
    let out = document.getElementById("locationResult");
    if (!navigator.geolocation) {
      showText(out, "المتصفح لا يدعم تحديد الموقع.");
      return;
    }

    showText(out, "جاري تحديد الموقع...");

    navigator.geolocation.getCurrentPosition(
      function (pos) {
        let lat = pos.coords.latitude.toFixed(3);
        let lon = pos.coords.longitude.toFixed(3);
        showText(out, "تم تحديد موقعك. خط العرض: " + lat + "، خط الطول: " + lon);
      },
      function () {
        showText(out, "لم نتمكن من تحديد الموقع. تأكد من السماح للمتصفح بالوصول للموقع.");
      }
    );
  });
}

// 9. إنشاء رمز QR للعضو
let qrEl = document.getElementById("qrCode");
let memberCode = document.getElementById("memberCode");
if (qrEl && memberCode && window.QRCode) {
  new QRCode(qrEl, {
    text: memberCode.textContent.trim(),
    width: 150,
    height: 150
  });
}

// دالة مساعدة لإيقاف الكاميرا
function stopCamera(stream, video) {
  if (stream) {
    let tracks = stream.getTracks();
    for (let i = 0; i < tracks.length; i++) {
      tracks[i].stop();
    }
  }
  if (video) {
    video.srcObject = null;
  }
}

// 10. تسجيل الحضور (يدوي + بالكاميرا)
let attendanceForm = document.getElementById("attendanceForm");
function checkAttendance(code) {
  let out = document.getElementById("attendanceResult");
  if (code === "FC-2026-1042") {
    let time = new Date().toLocaleTimeString("ar");
    showText(out, "تم تسجيل حضور العضو أحمد السالم بنجاح في " + time);
  } else {
    showText(out, "رقم العضوية غير موجود في البيانات التجريبية.");
  }
}

if (attendanceForm) {
  attendanceForm.addEventListener("submit", function (e) {
    e.preventDefault();
    let code = document.getElementById("attendanceCode").value.trim();
    checkAttendance(code);
  });
}

let startScanner = document.getElementById("startScanner");
let stopScanner = document.getElementById("stopScanner");
let cameraVideo = document.getElementById("cameraVideo");
let cameraStream = null;
let scanTimer = null;

if (startScanner) {
  startScanner.addEventListener("click", function () {
    let msg = document.getElementById("scannerMessage");
    if (!("BarcodeDetector" in window)) {
      showText(msg, "هذا المتصفح لا يدعم قراءة QR مباشرة. استخدم خانة رقم العضوية.");
      return;
    }

    navigator.mediaDevices.getUserMedia({ video: { facingMode: "environment" } })
      .then(function (stream) {
        cameraStream = stream;
        cameraVideo.srcObject = stream;
        let detector = new BarcodeDetector({ formats: ["qr_code"] });

        scanTimer = setInterval(function () {
          detector.detect(cameraVideo).then(function (codes) {
            if (codes.length > 0) {
              checkAttendance(codes[0].rawValue);
              clearInterval(scanTimer);
              scanTimer = null;
            }
          });
        }, 700);

        showText(msg, "وجّه الكاميرا نحو رمز العضو.");
      })
      .catch(function () {
        showText(msg, "تعذر تشغيل الكاميرا. اسمح بالوصول أو استخدم الإدخال اليدوي.");
      });
  });
}

if (stopScanner) {
  stopScanner.addEventListener("click", function () {
    if (scanTimer) {
      clearInterval(scanTimer);
      scanTimer = null;
    }
    stopCamera(cameraStream, cameraVideo);
    cameraStream = null;
    showText(document.getElementById("scannerMessage"), "تم إيقاف الكاميرا.");
  });
}

// 11. مسح باركود الطعام بالكاميرا
let startFoodScanner = document.getElementById("startFoodScanner");
let stopFoodScanner = document.getElementById("stopFoodScanner");
let foodCamera = document.getElementById("foodCamera");
let foodStream = null;
let foodTimer = null;

if (startFoodScanner) {
  startFoodScanner.addEventListener("click", function () {
    let msg = document.getElementById("foodScannerMessage");
    if (!("BarcodeDetector" in window)) {
      showText(msg, "متصفحك لا يدعم قراءة الباركود بالكاميرا. اكتب الرقم يدوياً.");
      return;
    }

    navigator.mediaDevices.getUserMedia({ video: { facingMode: "environment" } })
      .then(function (stream) {
        foodStream = stream;
        foodCamera.srcObject = stream;
        let detector = new BarcodeDetector({ formats: ["ean_13", "ean_8", "upc_a", "upc_e"] });

        foodTimer = setInterval(function () {
          detector.detect(foodCamera).then(function (codes) {
            if (codes.length > 0) {
              document.getElementById("barcodeInput").value = codes[0].rawValue;
              clearInterval(foodTimer);
              foodTimer = null;
              if (barcodeForm) {
                barcodeForm.requestSubmit();
              }
              showText(msg, "تمت قراءة الباركود والبحث عن المنتج.");
            }
          });
        }, 700);

        showText(msg, "وجّه الكاميرا نحو باركود المنتج.");
      })
      .catch(function () {
        showText(msg, "تعذر تشغيل الكاميرا. استخدم الإدخال اليدوي.");
      });
  });
}

if (stopFoodScanner) {
  stopFoodScanner.addEventListener("click", function () {
    if (foodTimer) {
      clearInterval(foodTimer);
      foodTimer = null;
    }
    stopCamera(foodStream, foodCamera);
    foodStream = null;
    showText(document.getElementById("foodScannerMessage"), "تم إيقاف الكاميرا.");
  });
}
