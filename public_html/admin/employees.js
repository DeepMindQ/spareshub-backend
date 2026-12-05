async function viewEmployees() {
  const {employees} = await api("/admin/employees");
  const roles = {
    dispatch: ["Dispatch", "डिस्पैच", "पाठवणी"], catalogue: ["Catalogue", "कैटलॉग", "कॅटलॉग"],
    support: ["Support", "सहायता", "सहाय्य"], finance: ["Finance", "वित्त", "वित्त"]
  };
  const label = words => words[{en: 0, hi: 1, mr: 2}[LANG] || 0];
  const options = selected => Object.entries(roles).map(([role, words]) =>
    `<option value="${role}" ${role === selected ? "selected" : ""}>${esc(label(words))}</option>`).join("");
  const active = label(["Active","सक्रिय","सक्रिय"]);
  $("#main").innerHTML = `<section class="card panel"><h2>${esc(t("nav_employees"))}</h2>
    <form id="newEmployee"><label>${esc(t("name"))}<input required maxlength="120" name="name"></label>
    <label>${esc(t("lg_email"))}<input required type="email" name="email"></label>
    <label>${esc(t("lg_pass"))} (12–72)<input required type="password" autocomplete="new-password" minlength="12" maxlength="72" name="password"></label>
    <label>${esc(t("role"))}<select name="role">${options("support")}</select></label>
    <button class="btn">${esc(label(["Create employee","कर्मचारी जोड़ें","कर्मचारी जोडा"]))}</button></form></section>
    <section class="card panel"><div class="tbl-wrap"><table><thead><tr><th>${esc(t("name"))}</th><th>${esc(t("lg_email"))}</th>
    <th>${esc(t("role"))}</th><th>${esc(active)}</th><th></th></tr></thead><tbody>
    ${employees.map(e => `<tr data-id="${Number(e.id)}"><td>${esc(e.name)}</td><td>${esc(e.email)}</td>
      <td><select aria-label="${esc(t("role"))}">${options(e.role)}</select></td>
      <td><input type="checkbox" aria-label="${esc(active)}" ${Number(e.is_active) ? "checked" : ""}></td>
      <td><button class="btn sm">${esc(t("save"))}</button></td></tr>`).join("")}</tbody></table></div></section>
    <p role="alert" class="err" id="employeeError"></p>`;
  async function save(button, method, body) {
    button.disabled = true;
    try {
      await api("/admin/employees", {method, body: JSON.stringify(body)});
      await viewEmployees();
      toast(t("saved"));
    } catch (e) { $("#employeeError").textContent = e.message; }
    finally { button.disabled = false; }
  }
  $("#newEmployee").onsubmit = e => {
    e.preventDefault();
    save(e.target.querySelector("button"), "POST", Object.fromEntries(new FormData(e.target)));
  };
  $$("#main tr[data-id]").forEach(row => {
    row.querySelector("button").onclick = e => save(e.target, "PUT", {id: Number(row.dataset.id),
      role: row.querySelector("select").value, active: row.querySelector("input").checked});
  });
}
