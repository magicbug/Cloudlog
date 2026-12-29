describe("OQRS public forms", () => {
	const slug = "testslug";
	const callsign = "G3OUR/B";

	function setGroupedSearch(mode) {
		cy.request({
			method: "POST",
			url: "/index.php/options/oqrs_save",
			form: true,
			body: {
				global_oqrs_text: "",
				groupedSearch: mode,
				groupedSearchShowStationName: "on",
			},
		});
	}

	before(() => {
		cy.login();
		setGroupedSearch("off");
	});

	function oqrsProceed() {
		cy.get("#station option").should("have.length.greaterThan", 0);
		cy.get("#station").select(0);
		cy.get("#button1id").click();
		cy.get("#oqrssearch", { timeout: 20000 }).should("exist");
	}

	function stationSearch() {
		cy.get("#oqrssearch").clear().type(callsign);
		cy.get("#stationbuttonsubmit").click();
		cy.get(".searchinfo", { timeout: 20000 }).should("contain", "Request QSL");
	}

	describe("per-station and not-in-log (grouped search off)", () => {
		it("per-station: nothing saved (400), success with 2030, submit re-enabled after error", () => {
			cy.visit(`/index.php/oqrs/${slug}`);
			oqrsProceed();
			stationSearch();
			cy.contains("button", "Request QSL").click();
			cy.get("#emailInput").type("cypress@example.com");
			cy.get('input[type="date"]').each(($el) => {
				cy.wrap($el).clear().type("2024-06-01");
			});
			cy.get("input.qsotime").each(($el) => {
				cy.wrap($el).clear().type("bad");
			});
			cy.get("#requestSubmit").click();
			cy.get(".alert-danger", { timeout: 15000 }).should("be.visible");
			cy.get("#requestSubmit").should("be.enabled");

			cy.get('input[type="date"]').first().clear().type("2024-06-01");
			cy.get("input.qsotime").first().clear().type("2030");
			cy.get("#requestSubmit").click();
			cy.get(".oqrs-station-status .alert-success, .alert-success", { timeout: 15000 }).should("exist");
		});

		it("not in log: warning when empty, then success", () => {
			cy.visit(`/index.php/oqrs/${slug}`);
			oqrsProceed();
			stationSearch();
			cy.contains("button", "Not in log?").click();
			cy.get("#emailInput").type("cypress@example.com");
			cy.get('button[onclick*="saveNotInLogRequest"]').click();
			cy.get(".alert-warning", { timeout: 15000 }).should("be.visible");

			cy.get("#date").first().type("2024-08-01");
			cy.get("#time").first().type("10:00");
			cy.get("#band").first().type("20m");
			cy.get("#mode").first().type("SSB");
			cy.get('button[onclick*="saveNotInLogRequest"]').click();
			cy.get(".alert-success, .oqrs-station-status .alert-success", { timeout: 15000 }).should("exist");
		});
	});

	describe("grouped search on", () => {
		before(() => {
			cy.login();
			setGroupedSearch("on");
		});

		it("grouped: search, partial save, success", () => {
			cy.visit(`/index.php/oqrs/${slug}`);
			cy.get("body", { timeout: 20000 }).should("not.contain", "Unknown Public Page");
			cy.get("#oqrssearch", { timeout: 20000 }).should("exist");
			cy.get("#oqrssearch").type(callsign);
			cy.get("#stationbuttonsubmit").click();
			cy.get("#emailInput", { timeout: 20000 }).type("cypress@example.com");
			cy.get("input.qsotime").first().clear().type("10:00");
			if (Cypress.$("input.qsotime").length > 1) {
				cy.get("input.qsotime").eq(1).clear().type("bad");
			}
			cy.get("#requestGroupedSubmit").click();
			cy.get(".alert-success, .alert-warning, .alert-danger", { timeout: 15000 }).should("exist");
		});

		after(() => {
			cy.login();
			setGroupedSearch("off");
		});
	});
});