document.addEventListener("DOMContentLoaded", () => {
  const form = document.getElementById("reservationForm");
  const formAlert = document.getElementById("formAlert");

  const fullNameInput = document.getElementById("fullName");
  const emailInput = document.getElementById("email");
  const guestsInput = document.getElementById("guests");
  const checkInInput = document.getElementById("checkIn");
  const checkOutInput = document.getElementById("checkOut");
  const roomTypeSelect = document.getElementById("roomType");
  const mealInputs = Array.from(document.querySelectorAll('input[name="meal_plan"]'));
  const extraInputs = Array.from(document.querySelectorAll('input[name="extras[]"]'));

  const summaryRate = document.getElementById("summaryRate");
  const summaryNights = document.getElementById("summaryNights");
  const summaryRoomTotal = document.getElementById("summaryRoomTotal");
  const summaryExtras = document.getElementById("summaryExtras");
  const summaryTax = document.getElementById("summaryTax");
  const summaryGrandTotal = document.getElementById("summaryGrandTotal");

  const TAX_RATE = 0.16;
  const MS_PER_DAY = 1000 * 60 * 60 * 24;

  function formatMoney(amount) {
    return new Intl.NumberFormat("en-US", {
      style: "currency",
      currency: "USD",
    }).format(amount);
  }

  function toLocalISODate(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, "0");
    const day = String(date.getDate()).padStart(2, "0");
    return `${year}-${month}-${day}`;
  }

  function getTodayISO() {
    return toLocalISODate(new Date());
  }

  function addDaysISO(isoDate, days) {
    const [y, m, d] = isoDate.split("-").map(Number);
    const dt = new Date(y, m - 1, d + days);
    return toLocalISODate(dt);
  }

  function calculateNights(startISO, endISO) {
    if (!startISO || !endISO) return 0;
    const [sy, sm, sd] = startISO.split("-").map(Number);
    const [ey, em, ed] = endISO.split("-").map(Number);
    const startUTC = Date.UTC(sy, sm - 1, sd);
    const endUTC = Date.UTC(ey, em - 1, ed);
    const diffDays = Math.round((endUTC - startUTC) / MS_PER_DAY);
    return diffDays > 0 ? diffDays : 0;
  }

  function setFieldError(input, errorId, message) {
    const errorEl = document.getElementById(errorId);
    if (message) {
      input.classList.add("invalid");
      errorEl.textContent = message;
      return false;
    }
    input.classList.remove("invalid");
    errorEl.textContent = "";
    return true;
  }

  function validateFullName() {
    const value = fullNameInput.value.trim();
    if (value.length < 2) {
      return setFieldError(fullNameInput, "fullNameError", "Please enter your full name (at least 2 characters).");
    }
    return setFieldError(fullNameInput, "fullNameError", "");
  }

  function validateEmail() {
    const value = emailInput.value.trim();
    const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailPattern.test(value)) {
      return setFieldError(emailInput, "emailError", "Please enter a valid email address.");
    }
    return setFieldError(emailInput, "emailError", "");
  }

  function validateGuests() {
    const guests = Number(guestsInput.value);
    if (!Number.isInteger(guests) || guests < 1 || guests > 6) {
      return setFieldError(guestsInput, "guestsError", "Guests must be between 1 and 6.");
    }
    return setFieldError(guestsInput, "guestsError", "");
  }

  function validateDates() {
    const today = getTodayISO();
    const checkIn = checkInInput.value;
    const checkOut = checkOutInput.value;

    let inValid = true;
    let outValid = true;

    if (!checkIn) {
      inValid = setFieldError(checkInInput, "checkInError", "Select a check-in date.");
    } else if (checkIn < today) {
      inValid = setFieldError(checkInInput, "checkInError", "Check-in cannot be in the past.");
    } else {
      inValid = setFieldError(checkInInput, "checkInError", "");
    }

    if (!checkOut) {
      outValid = setFieldError(checkOutInput, "checkOutError", "Select a check-out date.");
    } else if (checkIn && checkOut <= checkIn) {
      outValid = setFieldError(checkOutInput, "checkOutError", "Check-out must be after check-in.");
    } else {
      outValid = setFieldError(checkOutInput, "checkOutError", "");
    }

    return inValid && outValid;
  }

  function validateRoomType() {
    if (!roomTypeSelect.value) {
      return setFieldError(roomTypeSelect, "roomTypeError", "Please select a room category.");
    }
    return setFieldError(roomTypeSelect, "roomTypeError", "");
  }

  function updateCostEstimator() {
    const selectedOption = roomTypeSelect.options[roomTypeSelect.selectedIndex];
    const roomRate = Number(selectedOption?.dataset.rate || 0);

    const selectedMeal = mealInputs.find((radio) => radio.checked);
    const mealRate = Number(selectedMeal?.dataset.daily || 0);

    const nightlyRate = roomRate + mealRate;
    const nights = calculateNights(checkInInput.value, checkOutInput.value);
    const accommodationTotal = nightlyRate * nights;

    const extrasTotal = extraInputs
      .filter((cb) => cb.checked)
      .reduce((sum, cb) => sum + Number(cb.dataset.flat || 0), 0);

    const subtotal = accommodationTotal + extrasTotal;
    const tax = subtotal * TAX_RATE;
    const grandTotal = subtotal + tax;

    summaryRate.textContent = `${formatMoney(nightlyRate)} / night`;
    summaryNights.textContent = `${nights} ${nights === 1 ? "night" : "nights"}`;
    summaryRoomTotal.textContent = formatMoney(accommodationTotal);
    summaryExtras.textContent = formatMoney(extrasTotal);
    summaryTax.textContent = formatMoney(tax);
    summaryGrandTotal.textContent = formatMoney(grandTotal);
  }

  // Initialize sensible default dates (today + 1 night)
  const today = getTodayISO();
  checkInInput.min = today;
  checkInInput.value = today;
  checkOutInput.min = addDaysISO(today, 1);
  checkOutInput.value = addDaysISO(today, 1);

  checkInInput.addEventListener("change", () => {
    if (checkInInput.value) {
      const minOut = addDaysISO(checkInInput.value, 1);
      checkOutInput.min = minOut;
      if (!checkOutInput.value || checkOutInput.value <= checkInInput.value) {
        checkOutInput.value = minOut;
      }
    }
    validateDates();
    updateCostEstimator();
  });

  checkOutInput.addEventListener("change", () => {
    validateDates();
    updateCostEstimator();
  });

  fullNameInput.addEventListener("input", validateFullName);
  emailInput.addEventListener("input", validateEmail);
  guestsInput.addEventListener("input", validateGuests);
  roomTypeSelect.addEventListener("change", () => {
    validateRoomType();
    updateCostEstimator();
  });

  mealInputs.forEach((radio) => radio.addEventListener("change", updateCostEstimator));
  extraInputs.forEach((cb) => cb.addEventListener("change", updateCostEstimator));

  form.addEventListener("submit", (event) => {
    const isValid = [
      validateFullName(),
      validateEmail(),
      validateGuests(),
      validateDates(),
      validateRoomType(),
    ].every(Boolean);

    if (!isValid) {
      event.preventDefault();
      formAlert.textContent = "Please fix the highlighted fields before submitting your reservation.";
      formAlert.classList.remove("hidden");
      const firstInvalid = form.querySelector(".invalid");
      if (firstInvalid) {
        firstInvalid.focus();
      }
    } else {
      formAlert.textContent = "";
      formAlert.classList.add("hidden");
    }
  });

  updateCostEstimator();
});