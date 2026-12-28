export type EducationLevelOption = {
  value: string
  label: string
}

export declare const EDUCATION_LEVEL_OPTIONS: EducationLevelOption[]

export declare function educationLevelLabel(level: string | null | undefined): string
