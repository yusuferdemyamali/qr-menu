import { Loader2Icon } from "lucide-react"

import { cn } from "@/lib/utils"
import { useTranslation } from "@/lib/i18n/use-translation"

function Spinner({ className, ...props }: React.ComponentProps<"svg">) {
  const { t } = useTranslation("ui")
  return (
    <Loader2Icon
      role="status"
      aria-label={t("loading", { defaultValue: "Loading" })}
      className={cn("size-4 animate-spin", className)}
      {...props}
    />
  )
}

export { Spinner }
