import type { Project } from "../auth/types";

/** Building number and address, when the project has them. */
export function projectSiteMeta(project: Pick<Project, "building_number" | "address"> | null | undefined): string {
  if (!project) return "";
  return [project.building_number ? `Bldg ${project.building_number}` : "", project.address ?? ""]
    .map((part) => part.trim())
    .filter(Boolean)
    .join(" · ");
}
