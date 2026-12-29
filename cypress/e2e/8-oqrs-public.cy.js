describe("OQRS public forms", () => {
	const slug = "testslug";
	const callsign = "G3OUR/B";
	const email = "cypress-oqrs@example.com";
	const MSG_NOTHING_SAVED =
		"No QSO lines could be saved. Check the date, time, band and mode values.";
	const MSG_PARTIAL =
		"Some QSO lines were saved, but others were skipped because they were invalid.";
	const MSG_QSL_SAVED = "Your QSL request has been saved!";
	const MSG_NOT_IN_LOG_SAVED = "Your not in log query has been saved!";

	function setGroupedSearch(mode) {
		cy.login();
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

	function oqrsProceedPerStation() {
		cy.get("#station option").should("have.length.greaterThan", 0);
		cy.get("#station").select(0);
		cy.get("#button1id").click();
		cy.get("#oqrssearch", { timeout: 20000 }).should("exist");
		cy.get("#oqrssearch").clear().type(callsign);
		cy.get("#stationbuttonsubmit").click();
		cy.get(".searchinfo", { timeout: 20000 }).should("contain", "Request QSL");
	}

	function fillRequestRows(dates, times) {
		cy.get(".result-table tbody tr").should("have.length", dates.length);
		cy.get(".result-table tbody tr").each(($row, index) => {
			cy.wrap($row).find('input[type="date"]').clear().type(dates[index]);
			cy.wrap($row).find("input.qsotime").clear().type(times[index]);
		});
	}

	describe("per-station request", () => {
		before(() => {
			setGroupedSearch("off");
		});

		beforeEach(() => {
			cy.visit(`/index.php/oqrs/${slug}`);
			oqrsProceedPerStation();
			cy.contains("button", "Request QSL").click();
			cy.get("#emailInput").should("exist");
			cy.get("#emailInput").clear().type(email);
		});

		it("returns 400 and shows danger when nothing can be saved", () => {
			cy.intercept("POST", "**/index.php/oqrs/save_oqrs_request").as("save");
			fillRequestRows(["2024-06-01", "2024-06-01"], ["bad", "bad"]);
			cy.get("#requestSubmit").click();
			cy.wait("@save").its("response.statusCode").should("eq", 400);
			cy.get(".alert-danger").should("contain", MSG_NOTHING_SAVED);
			cy.get("#requestSubmit").should("be.enabled");
		});

		it("returns 422 and shows partial message for a mixed submission", () => {
			cy.intercept("POST", "**/index.php/oqrs/save_oqrs_request").as("save");
			fillRequestRows(["2024-06-01", "2024-06-01"], ["10:00", "bad"]);
			cy.get("#requestSubmit").click();
			cy.wait("@save").its("response.statusCode").should("eq", 422);
			cy.get(".oqrs-station-status .alert-success").should("contain", MSG_PARTIAL);
		});

		it("returns 200 and shows success for a valid submission", () => {
			cy.intercept("POST", "**/index.php/oqrs/save_oqrs_request").as("save");
			fillRequestRows(["2024-06-01", "2024-06-01"], ["20:30", "14:15"]);
			cy.get("#requestSubmit").click();
			cy.wait("@save").its("response.statusCode").should("eq", 200);
			cy.get(".oqrs-station-status .alert-success").should("contain", MSG_QSL_SAVED);
		});
	});

	describe("grouped request", () => {
		before(() => {
			setGroupedSearch("on");
		});

		after(() => {
			setGroupedSearch("off");
		});

		beforeEach(() => {
			cy.visit(`/index.php/oqrs/${slug}`);
			cy.get("#oqrssearch", { timeout: 20000 }).should("exist");
			cy.get("#oqrssearch").clear().type(callsign);
			cy.get("#stationbuttonsubmit").click();
			cy.get("#emailInput", { timeout: 20000 }).should("exist");
			cy.get(".result-table tbody tr").should("have.length", 2);
			cy.get("#emailInput").clear().type(email);
		});

		it("returns 400 and shows danger when nothing can be saved", () => {
			cy.intercept("POST", "**/index.php/oqrs/save_oqrs_request_grouped").as("save");
			fillRequestRows(["2024-06-01", "2024-06-01"], ["bad", "bad"]);
			cy.get("#requestGroupedSubmit").click();
			cy.wait("@save").its("response.statusCode").should("eq", 400);
			cy.get(".alert-danger").should("contain", MSG_NOTHING_SAVED);
			cy.get("#requestGroupedSubmit").should("be.enabled");
		});

		it("returns 422 and shows partial message for a mixed submission", () => {
			cy.intercept("POST", "**/index.php/oqrs/save_oqrs_request_grouped").as("save");
			fillRequestRows(["2024-06-01", "2024-06-01"], ["10:00", "bad"]);
			cy.get("#requestGroupedSubmit").click();
			cy.wait("@save").its("response.statusCode").should("eq", 422);
			cy.get(".oqrs-station-status .alert-success").should("contain", MSG_PARTIAL);
		});

		it("returns 200 and shows success for a valid submission", () => {
			cy.intercept("POST", "**/index.php/oqrs/save_oqrs_request_grouped").as("save");
			fillRequestRows(["2024-06-01", "2024-06-01"], ["10:00", "14:15"]);
			cy.get("#requestGroupedSubmit").click();
			cy.wait("@save").its("response.statusCode").should("eq", 200);
			cy.get(".oqrs-station-status .alert-success").should("contain", MSG_QSL_SAVED);
		});
	});

	describe("not in log request", () => {
		before(() => {
			setGroupedSearch("off");
		});

		beforeEach(() => {
			cy.visit(`/index.php/oqrs/${slug}`);
			oqrsProceedPerStation();
			cy.contains("button", "Not in log?").click();
			cy.get("#emailInput").should("exist");
			cy.get("#emailInput").clear().type(email);
		});

		function fillNotInLogRows(rows) {
			cy.contains("button", "Add line").click();
			cy.get(".notinlog-table tbody tr").should("have.length", rows.length);
			cy.get(".notinlog-table tbody tr").each(($row, index) => {
				cy.wrap($row).find("#date").clear().type(rows[index].date);
				cy.wrap($row).find("#time").clear().type(rows[index].time);
				cy.wrap($row).find("#band").clear().type(rows[index].band);
				cy.wrap($row).find("#mode").clear().type(rows[index].mode);
			});
		}

		it("returns 400 and shows danger when nothing can be saved", () => {
			cy.intercept("POST", "**/index.php/oqrs/save_not_in_log").as("save");
			fillNotInLogRows([
				{ date: "2024-08-01", time: "bad", band: "20m", mode: "SSB" },
				{ date: "2024-08-02", time: "bad", band: "40m", mode: "CW" },
			]);
			cy.get('button[onclick*="saveNotInLogRequest"]').click();
			cy.wait("@save").its("response.statusCode").should("eq", 400);
			cy.get(".alert-danger").should("contain", MSG_NOTHING_SAVED);
			cy.get('button[onclick*="saveNotInLogRequest"]').should("be.enabled");
		});

		it("returns 422 and shows partial message for a mixed submission", () => {
			cy.intercept("POST", "**/index.php/oqrs/save_not_in_log").as("save");
			fillNotInLogRows([
				{ date: "2024-08-01", time: "10:00", band: "20m", mode: "SSB" },
				{ date: "2024-08-02", time: "bad", band: "40m", mode: "CW" },
			]);
			cy.get('button[onclick*="saveNotInLogRequest"]').click();
			cy.wait("@save").its("response.statusCode").should("eq", 422);
			cy.get(".oqrs-station-status .alert-success").should("contain", MSG_PARTIAL);
		});

		it("returns 200 and shows success for a valid submission", () => {
			cy.intercept("POST", "**/index.php/oqrs/save_not_in_log").as("save");
			fillNotInLogRows([
				{ date: "2024-08-01", time: "10:00", band: "20m", mode: "SSB" },
				{ date: "2024-08-02", time: "11:00", band: "40m", mode: "CW" },
			]);
			cy.get('button[onclick*="saveNotInLogRequest"]').click();
			cy.wait("@save").its("response.statusCode").should("eq", 200);
			cy.get(".oqrs-station-status .alert-success").should("contain", MSG_NOT_IN_LOG_SAVED);
		});
	});
});