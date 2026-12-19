/* SAMPLE DATA for the demo report. It does not belong to any client.
   computer, phone: real daily page views of the English Wikipedia page "Thar Desert", 7 September to 13 December 2026,
   from the open Wikimedia Pageviews API (https://wikimedia.org/api/rest_v1/, CC0).
   Everything else here is made up for the demo. A real version must load each client's own data from a server. */
window.reportData = {
  start: '2026-09-07',
  computer: [159, 144, 165, 121, 149, 91, 70, 132, 166, 135, 165, 126, 87, 90, 127, 147, 106, 134, 103, 85, 97, 141, 133, 135, 123, 125, 102, 127, 169, 128, 124, 131, 107, 104, 102, 113, 127, 148, 153, 111, 99, 88, 140, 129, 110, 129, 114, 79, 118, 145, 135, 124, 141, 147, 101, 78, 116, 143, 122, 106, 112, 71, 73, 128, 135, 106, 136, 122, 87, 116, 139, 150, 145, 147, 138, 92, 116, 131, 135, 123, 127, 106, 111, 108, 164, 142, 126, 138, 148, 108, 100, 162, 133, 170, 126, 123, 81, 95],
  phone: [382, 297, 317, 316, 299, 374, 320, 336, 310, 319, 341, 320, 258, 343, 333, 320, 315, 297, 287, 353, 329, 339, 310, 278, 272, 339, 320, 356, 299, 330, 268, 270, 269, 246, 274, 251, 230, 297, 252, 244, 224, 288, 298, 289, 263, 259, 258, 228, 285, 251, 264, 242, 247, 227, 234, 289, 245, 253, 197, 212, 215, 220, 203, 261, 248, 268, 265, 279, 303, 324, 276, 250, 245, 247, 226, 253, 307, 271, 246, 252, 220, 242, 254, 273, 266, 233, 218, 246, 214, 224, 275, 222, 242, 232, 208, 209, 233, 217],
  // made up: page load time in seconds, one per week
  loadTime: [2.9, 2.8, 2.8, 2.6, 2.4, 2.5, 2.3, 2.1, 2.2, 2.0, 1.9, 1.9, 1.8, 1.7],
  // made up: share of visits, in percent
  pages: [['Home', 45], ['Services', 24], ['Contact', 15], ['About', 11], ['Privacy', 5]],
  sources: [['Google search', 44], ['Google Maps', 22], ['WhatsApp', 15], ['Typed the address', 12], ['Social media', 7]],
};
