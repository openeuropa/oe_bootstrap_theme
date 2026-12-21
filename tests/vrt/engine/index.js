// @ts-check
// Single entry point of the VRT engine. The engine is project agnostic: all
// project data comes from vrt.config.json and vrt.scenarios.json.
const { defineVrtConfig } = require("./defineVrtConfig");
const { registerScenarios } = require("./registerScenarios");

module.exports = { defineVrtConfig, registerScenarios };
