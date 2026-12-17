window.XPApi = {
  async post(path, data = {}) {
    const session = await fetch("/api/auth/me");
    if (!session.ok) throw new Error("Could not start your session.");
    const { csrfToken } = await session.json();
    const response = await fetch("/api/" + path, {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
      body: JSON.stringify(data)
    });
    const result = await response.json();
    if (!response.ok) throw Object.assign(new Error(result.message), { fields: result.fields });
    return result;
  },
  async logout() {
    try {
      await this.post("auth/logout");
      location.replace("/index.html");
    } catch (error) {
      alert(error.message);
    }
  }
};
